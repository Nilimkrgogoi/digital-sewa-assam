<?php
// config/database.php - Database connection & system helper functions

// Force Indian Standard Time (IST - Asia/Kolkata UTC+05:30) for all dates & timestamps
date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Load .env file from project root if present (useful for Supabase credentials)
$envFile = __DIR__ . '/../.env';
if (is_file($envFile) && is_readable($envFile)) {
    $envLines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }
        list($k, $v) = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if ((substr($v, 0, 1) === '"' && substr($v, -1) === '"') || (substr($v, 0, 1) === "'" && substr($v, -1) === "'")) {
            $v = substr($v, 1, -1);
        }
        if ($k !== '' && getenv($k) === false) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}

// Supabase PostgreSQL Connection Configuration
// Provide SUPABASE_DB_URL / DATABASE_URL in .env or environment, OR set the individual DB_* variables below.
$supabaseDbUrl = getenv('SUPABASE_DB_URL') ?: (getenv('DATABASE_URL') ?: '');

if ($supabaseDbUrl !== '') {
    $parsedUrl = parse_url($supabaseDbUrl);
    $db_host = $parsedUrl['host'] ?? '127.0.0.1';
    $db_port = (string)($parsedUrl['port'] ?? '5432');
    $db_user = isset($parsedUrl['user']) ? rawurldecode($parsedUrl['user']) : 'postgres';
    $db_pass = isset($parsedUrl['pass']) ? rawurldecode($parsedUrl['pass']) : '';
    $db_name = isset($parsedUrl['path']) ? ltrim($parsedUrl['path'], '/') : 'postgres';
    if ($db_name === '') {
        $db_name = 'postgres';
    }
    $queryParams = [];
    if (!empty($parsedUrl['query'])) {
        parse_str($parsedUrl['query'], $queryParams);
    }
    $db_sslmode = $queryParams['sslmode'] ?? 'require';
} else {
    $db_host = getenv('DB_HOST') ?: 'db.YOUR_PROJECT_REF.supabase.co';
    $db_port = getenv('DB_PORT') ?: '5432';
    $db_name = getenv('DB_NAME') ?: 'postgres';
    $db_user = getenv('DB_USER') ?: 'postgres';
    $db_pass = (getenv('DB_PASS') !== false) ? getenv('DB_PASS') : '';
    $db_sslmode = getenv('DB_SSLMODE') ?: 'require';
}

// SMS Gateway Configuration (e.g., Fast2SMS, Twilio, Textlocal)
// Insert your SMS provider API key below to dispatch real SMS text messages directly to citizen phones.
define('SMS_GATEWAY_API_KEY', '');

if (!extension_loaded('pdo_pgsql')) {
    die("Database Configuration Error: PHP extension 'pdo_pgsql' is required to connect to Supabase PostgreSQL. Please enable pdo_pgsql in php.ini or run via Docker.");
}

try {
    $dsn = "pgsql:host=$db_host;port=$db_port;dbname=$db_name;sslmode=$db_sslmode";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    try {
        $pdo->exec("SET TIME ZONE 'Asia/Kolkata'");
    } catch (Exception $tzEx) {}

    // Ensure uploads, uploads/issued and uploads/qr directories exist
    $issuedDir = __DIR__ . '/../uploads/issued/';
    if (!is_dir($issuedDir)) {
        @mkdir($issuedDir, 0755, true);
    }
    $qrDir = __DIR__ . '/../uploads/qr/';
    if (!is_dir($qrDir)) {
        @mkdir($qrDir, 0755, true);
    }

} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(503);
    exit("Database temporarily unavailable. Please try again later.");
}

// ---------------- Helper Functions ----------------

function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function is_admin() {
    return is_logged_in() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function require_login($redirect_to = null) {
    if (!is_logged_in()) {
        $target = $redirect_to ? urlencode($redirect_to) : urlencode($_SERVER['REQUEST_URI'] ?? '');
        header("Location: login.php?redirect=" . $target);
        exit;
    }
}

function require_admin() {
    if (!is_admin()) {
        header("Location: ../admin/login.php?error=unauthorized");
        exit;
    }
}

function get_current_user_data($pdo) {
    if (!is_logged_in()) return null;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

function sanitize($data) {
    return str_replace("\0", '', trim((string)($data ?? '')));
}

function safe_redirect_target($url, $default = 'dashboard.php') {
    $url = trim((string)$url);
    if ($url === '') {
        return $default;
    }
    // Disallow protocol-relative URLs, external schemes, and header injection characters
    if (preg_match('/[\r\n]/', $url) || strpos($url, '//') === 0 || preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*:#', $url)) {
        return $default;
    }
    return $url;
}

function format_currency($amount) {
    return '₹' . number_format((float)$amount, 2);
}

function format_date($datetime) {
    if (!$datetime) return 'N/A';
    return date('d M Y, h:i A', strtotime($datetime));
}

function generate_app_id() {
    return 'DSA-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function get_status_badge($status) {
    switch (strtolower($status)) {
        case 'submitted':
            return '<span class="status-badge badge-submitted">Submitted</span>';
        case 'under_review':
            return '<span class="status-badge badge-review">Under Review</span>';
        case 'approved':
            return '<span class="status-badge badge-approved">Approved</span>';
        case 'completed':
            return '<span class="status-badge badge-completed">Completed</span>';
        case 'rejected':
            return '<span class="status-badge badge-rejected">Rejected</span>';
        case 'processing':
        case 'pending':
            return '<span class="status-badge badge-pending">Processing</span>';
        default:
            return '<span class="status-badge">' . htmlspecialchars(ucfirst($status)) . '</span>';
    }
}

/**
 * Return the site logo HTML for citizen pages (relative path from root)
 */
function logo_html($link = 'index.php') {
    return '<a href="' . $link . '" class="logo">
        <img src="assets/images/logo.jpg" alt="Digital Sewa Assam Logo" class="logo-img">
        <span>Digital Sewa <b>Assam</b></span>
    </a>';
}

/**
 * Return the site logo HTML for admin pages (one level deep)
 */
function logo_html_admin($link = 'dashboard.php') {
    return '<a href="' . $link . '" class="logo" style="color:#ffffff; font-weight: 800; text-decoration: none;">
        <img src="../assets/images/logo.jpg" alt="Digital Sewa Assam Logo" class="logo-img" style="border: 2px solid #38bdf8;">
        <span style="color: #ffffff; font-size: 19px; font-weight: 800;">Digital Sewa <b style="color: #38bdf8; font-weight: 800;">Admin</b></span>
    </a>';
}

/**
 * Return service logo image HTML or fallback icon
 */
function get_service_logo_html($name, $prefix = '') {
    $n = strtolower($name);
    $img = '';
    
    if (strpos($n, 'pan') !== false) {
        $img = $prefix . 'assets/images/services/pan.svg';
    } elseif (strpos($n, 'aadhaar') !== false || strpos($n, 'adhaar') !== false || strpos($n, 'mobile') !== false) {
        $img = $prefix . 'assets/images/services/aadhaar.svg';
    } elseif (strpos($n, 'voter') !== false || strpos($n, 'epic') !== false) {
        $img = $prefix . 'assets/images/services/voter.svg';
    } elseif (strpos($n, 'licence') !== false || strpos($n, 'license') !== false || strpos($n, 'dl') !== false) {
        $img = $prefix . 'assets/images/services/dl.svg';
    } elseif (strpos($n, 'cmaaa') !== false || strpos($n, 'atmanirbhar') !== false) {
        $img = $prefix . 'assets/images/services/cmaaa.svg';
    } elseif (strpos($n, 'sewa') !== false || strpos($n, 'setu') !== false || strpos($n, 'employment') !== false) {
        $img = $prefix . 'assets/images/services/sewasetu.svg';
    } elseif (strpos($n, 'abha') !== false || strpos($n, 'health') !== false) {
        $img = $prefix . 'assets/images/services/abha.svg';
    } elseif (strpos($n, 'eshram') !== false || strpos($n, 'shram') !== false) {
        $img = $prefix . 'assets/images/services/eshram.svg';
    } elseif (strpos($n, 'jamabandi') !== false || strpos($n, 'khajana') !== false || strpos($n, 'dharitree') !== false) {
        $img = $prefix . 'assets/images/services/land.svg';
    } elseif (strpos($n, 'resume') !== false || strpos($n, 'cv') !== false || strpos($n, 'biodata') !== false) {
        $img = $prefix . 'assets/images/services/resume.svg';
    } elseif (strpos($n, 'income') !== false || strpos($n, 'caste') !== false || strpos($n, 'certificate') !== false) {
        $img = $prefix . 'assets/images/services/certificate.svg';
    } elseif (strpos($n, 'birth') !== false) {
        $img = $prefix . 'assets/images/services/birth.svg';
    } elseif (strpos($n, 'bank') !== false) {
        $img = $prefix . 'assets/images/services/bank.svg';
    } elseif (strpos($n, 'farmer') !== false || strpos($n, 'kisan') !== false) {
        $img = $prefix . 'assets/images/services/farmer.svg';
    } elseif (strpos($n, 'scholarship') !== false || strpos($n, 'scholaship') !== false || strpos($n, 'college') !== false || strpos($n, 'admission') !== false) {
        $img = $prefix . 'assets/images/services/education.svg';
    } elseif (strpos($n, 'job') !== false) {
        $img = $prefix . 'assets/images/services/job.svg';
    } elseif (strpos($n, 'surya') !== false || strpos($n, 'solar') !== false) {
        $img = $prefix . 'assets/images/services/solar.svg';
    }

    if (!empty($img)) {
        return '<img src="' . htmlspecialchars($img) . '" alt="' . htmlspecialchars($name) . ' Logo" class="service-logo-img">';
    }
    return '<span class="service-icon emoji">📄</span>';
}

/**
 * Retrieve a single portal setting value
 */
function get_portal_setting($key, $default = '') {
    global $pdo;
    try {
        if ($pdo) {
            $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
            $stmt->execute([$key]);
            $val = $stmt->fetchColumn();
            if ($val !== false && $val !== null) {
                return $val;
            }
        }
    } catch (Exception $e) {}
    return $default;
}

/**
 * Retrieve all portal settings as associative array
 */
function get_portal_settings() {
    global $pdo;
    $settings = [];
    try {
        if ($pdo) {
            $rows = $pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll();
            foreach ($rows as $r) {
                $settings[$r['setting_key']] = $r['setting_value'];
            }
        }
    } catch (Exception $e) {}
    return $settings;
}

/**
 * Update or insert a portal setting
 */
function update_portal_setting($key, $value) {
    global $pdo;
    try {
        if ($pdo) {
            $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) 
                                   ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = NOW()");
            return $stmt->execute([$key, $value]);
        }
    } catch (Exception $e) {}
    return false;
}

/**
 * Return required and optional documents definition for a given service.
 * First checks if custom required_docs is configured by Admin in the database.
 */
function get_service_required_documents($serviceName, $serviceId = null) {
    global $pdo;

    // 1. Check custom documents configured in database
    try {
        if ($pdo) {
            $svcRow = null;
            if ($serviceId) {
                $sStmt = $pdo->prepare("SELECT id, service_name, required_docs FROM services WHERE id = ? LIMIT 1");
                $sStmt->execute([(int)$serviceId]);
                $svcRow = $sStmt->fetch();
            } elseif (!empty($serviceName)) {
                $sStmt = $pdo->prepare("SELECT id, service_name, required_docs FROM services WHERE service_name = ? LIMIT 1");
                $sStmt->execute([$serviceName]);
                $svcRow = $sStmt->fetch();
            }

            if ($svcRow && !empty($svcRow['required_docs'])) {
                $raw = trim($svcRow['required_docs']);
                $docList = [];

                if ($raw[0] === '[' || $raw[0] === '{') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $docList = $decoded;
                    }
                }

                if (empty($docList)) {
                    $lines = preg_split('/[\r\n,\|]+/', $raw);
                    foreach ($lines as $l) {
                        $l = trim($l);
                        if (!empty($l)) {
                            $docList[] = ['name' => $l, 'desc' => 'Upload clear scan/copy of ' . $l, 'required' => true];
                        }
                    }
                }

                if (!empty($docList)) {
                    $result = [];
                    $idx = 1;
                    foreach ($docList as $d) {
                        $dName = is_array($d) ? ($d['name'] ?? "Document $idx") : $d;
                        $dDesc = is_array($d) ? ($d['desc'] ?? 'Upload clear document scan/copy') : 'Upload clear document scan/copy';
                        $dReq = is_array($d) ? ($d['required'] ?? true) : true;
                        $result['doc' . $idx] = [
                            'num' => $idx,
                            'name' => $dName,
                            'desc' => $dDesc,
                            'required' => (bool)$dReq
                        ];
                        $idx++;
                    }
                    return $result;
                }
            }
        }
    } catch (Exception $e) {
        // Fallback to presets
    }

    $n = strtolower($serviceName);

    // PAN Card Correction
    if (strpos($n, 'pan') !== false && (strpos($n, 'correction') !== false || strpos($n, 'update') !== false)) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Existing PAN Card Copy / Proof of PAN', 'desc' => 'Copy of current PAN card or allotment letter', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Proof of Identity (Aadhaar Card)', 'desc' => 'Clear copy of Aadhaar Card', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Proof of Address (Aadhaar / Voter / Electricity Bill)', 'desc' => 'Valid residential proof', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Proof for Requested Correction', 'desc' => 'Document supporting change (10th Admit, Birth Cert, or Gazette copy)', 'required' => true],
            'doc5' => ['num' => 5, 'name' => 'Recent Passport Size Color Photograph', 'desc' => 'Clear photo with white background', 'required' => true],
            'doc6' => ['num' => 6, 'name' => 'Signature Specimen / Thumb Impression', 'desc' => 'Clear signature on white paper', 'required' => false],
        ];
    }

    // Voter Card Correction
    if (strpos($n, 'voter') !== false && (strpos($n, 'correction') !== false || strpos($n, 'update') !== false)) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Existing Voter Card (EPIC) Copy', 'desc' => 'Front and back scan of current Voter ID card', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Proof of Identity & Residence (Aadhaar / Ration Card)', 'desc' => 'Clear copy of Aadhaar Card or Ration Card', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Proof Supporting Correct Details', 'desc' => 'Birth Cert, 10th Admit Card, or Land Record showing correct Name/DOB', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Recent Passport Size Photograph', 'desc' => 'Color passport photograph', 'required' => false],
        ];
    }

    // Voter Certified Copy Apply
    if (strpos($n, 'voter') !== false && (strpos($n, 'certif') !== false || strpos($n, 'copy') !== false)) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Voter ID (EPIC) / Part & Serial No Details', 'desc' => 'Copy of Voter ID card or voter slip reference', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Applicant Identity Proof (Aadhaar Card)', 'desc' => 'Clear copy of official ID', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Proof of Residence in Assam', 'desc' => 'Aadhaar Card, Land Document, or Electricity Bill', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Requisition / Purpose Note', 'desc' => 'Mention court case, NRC, or legal purpose if applicable', 'required' => false],
        ];
    }

    // ABHA Card Apply
    if (strpos($n, 'abha') !== false || strpos($n, 'health') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Aadhaar Card (Mobile Linked for OTP)', 'desc' => 'Clear copy of Aadhaar Card with active phone number for instant OTP', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Supporting / Existing Health ID', 'desc' => 'Previous health card, ration card, or phone number proof', 'required' => false],
        ];
    }

    // eShram Card
    if (strpos($n, 'eshram') !== false || strpos($n, 'shram') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Aadhaar Card Copy', 'desc' => 'Clear copy of Aadhaar Card', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Bank Account Passbook Copy', 'desc' => 'Front page of bank passbook showing Account Number & IFSC', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Active Mobile Number Proof / Nominee Aadhaar', 'desc' => 'Nominee details or occupation proof', 'required' => false],
        ];
    }

    // Jamabandi Land Document Apply
    if (strpos($n, 'jamabandi') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Land Patta / Dag / Mouza Details Note', 'desc' => 'Details of Patta No, Dag No, Revenue Village, Mouza, Circle & District', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Applicant Identity Proof (Aadhaar / Voter ID)', 'desc' => 'Clear copy of official photo ID', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Previous Khajana Receipt / Sale Deed Copy', 'desc' => 'Latest land revenue receipt or registered deed copy', 'required' => false],
        ];
    }

    // Land Revenue (Khajana)
    if (strpos($n, 'khajana') !== false || (strpos($n, 'land') !== false && strpos($n, 'revenue') !== false)) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Latest Land Revenue Receipt (Previous Khajana Rasid / খাজনাৰ ৰছিদ)', 'desc' => 'Up-to-date or previous tax receipt copy', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Land Patta / Jamabandi Copy', 'desc' => 'Copy of Patta document or Dharitree Jamabandi extract', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Pattadar / Applicant Identity Proof (Aadhaar / Voter)', 'desc' => 'Aadhaar or Voter ID of landholder/applicant', 'required' => true],
        ];
    }

    // CV / Resume Making
    if (strpos($n, 'cv') !== false || strpos($n, 'resume') !== false || strpos($n, 'biodata') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Educational Certificates & Marksheets', 'desc' => 'Scans of 10th, 12th, Degree or highest qualification certificates', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Draft Biodata / Personal Details Note', 'desc' => 'Text note or handwritten list of work history, skills & contact details', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Recent Passport Size Color Photograph', 'desc' => 'Clear professional photo for resume header', 'required' => false],
            'doc4' => ['num' => 4, 'name' => 'Work Experience / Training Certificates', 'desc' => 'Experience letters, computer course diploma, or internship certs', 'required' => false],
        ];
    }

    // Sewa Setu - Employment Exchange
    if ((strpos($n, 'sewa') !== false || strpos($n, 'setu') !== false) && strpos($n, 'employment') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Educational Qualification Certificates & Marksheets', 'desc' => 'All educational certificates (HSLC, HS, Degree/Diploma)', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Proof of Age (HSLC Admit Card / Birth Certificate)', 'desc' => 'Valid DOB proof document', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Proof of Residence in Assam (PRC / Voter Card / Aadhaar)', 'desc' => 'Permanent residence proof within Assam', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Recent Passport Size Color Photograph', 'desc' => 'Clear passport photo', 'required' => true],
            'doc5' => ['num' => 5, 'name' => 'Caste Certificate (If Applicable)', 'desc' => 'SC, ST, OBC, MOBC or EWS certificate', 'required' => false],
            'doc6' => ['num' => 6, 'name' => 'Skill / Computer / Experience Certificate', 'desc' => 'Any additional vocational training diplomas', 'required' => false],
        ];
    }

    // Sewa Setu - Citizen Certificates
    if (strpos($n, 'sewa') !== false || strpos($n, 'setu') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Proof of Identity (Aadhaar / Voter ID)', 'desc' => 'Clear official government ID', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Proof of Residence in Assam (PRC / Land Doc / Electricity Bill)', 'desc' => 'Residential address proof', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Gaon Burah / Mouzadar Recommendation Certificate', 'desc' => 'Local authority recommendation letter', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Land Revenue Receipt / Supporting Documentation', 'desc' => 'Up-to-date Khajana receipt or family tree record', 'required' => false],
        ];
    }

    // CMAAA Apply (Chief Minister's Atmanirbhar Asom Abhijan)
    if (strpos($n, 'cmaaa') !== false || strpos($n, 'atmanirbhar') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Educational Qualification (Min Class 10 / 12 / ITI / Degree)', 'desc' => 'Pass certificate of highest qualification', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Proof of Age & Identity (HSLC Admit / Aadhaar Card)', 'desc' => 'Age between 28-40 (or relaxed category) with DOB proof', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Proof of Permanent Residence in Assam (PRC / Voter Card)', 'desc' => 'PRC or Voter ID issued in Assam', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Bank Account Passbook (Showing IFSC & Account No)', 'desc' => 'Active personal bank account details for subsidy disbursement', 'required' => true],
            'doc5' => ['num' => 5, 'name' => 'Passport Size Color Photograph', 'desc' => 'Clear passport photo', 'required' => true],
            'doc6' => ['num' => 6, 'name' => 'Business Project Concept / Skill Training Certificate', 'desc' => 'Proposed enterprise plan, trade details or ITI/MSME certificate', 'required' => false],
        ];
    }

    // Income Certificate
    if (strpos($n, 'income') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Address Proof (Aadhaar / Voter / Ration Card)', 'desc' => 'Aadhaar Card, Voter Card or Ration Card', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Identity Proof (Aadhaar / Voter / PAN Card)', 'desc' => 'Aadhaar Card or Voter Card', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Land Revenue Receipt (Up-to-date Khajana Rasid)', 'desc' => 'Latest land tax receipt (খাজনাৰ ৰছিদ)', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Salary Slip (If Salaried Person)', 'desc' => 'Required for salaried applicants (দৰমহাৰ পত্ৰ)', 'required' => false],
            'doc5' => ['num' => 5, 'name' => 'Gaon Burah Certificate / Recommendation', 'desc' => 'Village headman certificate (গাঁওবুঢ়াৰ প্ৰমাণ পত্ৰ)', 'required' => false],
            'doc6' => ['num' => 6, 'name' => 'Ration Card / Other Supporting Document', 'desc' => 'Ration card or application copy', 'required' => false],
        ];
    }

    // Caste Certificate
    if (strpos($n, 'caste') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => "Applicant's Photo (পাছপৰ্ট আকাৰৰ ফটো)", 'desc' => 'Clear recent passport photograph', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Proof of Date of Birth (Birth Certificate / Aadhaar / PAN / Admit Card)', 'desc' => 'Birth Certificate, Aadhaar, PAN or School Admit Card', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Proof of Residence (Aadhaar / Voter / PRC / Land Doc / Electricity Bill)', 'desc' => 'Aadhaar Card, Voter Card, PRC or Ration Card', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Caste Certificate of Father / Parent', 'desc' => "Father's existing caste certificate (পিতৃৰ জাতিৰ প্ৰমাণ পত্ৰ)", 'required' => true],
            'doc5' => ['num' => 5, 'name' => 'Recommendation of Authorized Caste/Tribe Organization / Gaon Burah', 'desc' => 'Community / organization recommendation letter', 'required' => false],
            'doc6' => ['num' => 6, 'name' => 'Any Other Document (Voter List / Affidavit / Existing Caste Doc)', 'desc' => 'Voter list copy, court affidavit, or supporting paper', 'required' => false],
        ];
    }

    // PAN Card Apply
    if (strpos($n, 'pan') !== false) {
        return [
            'doc1' => ['num' => 1, 'name' => 'Proof of Identity (Aadhaar Card / Voter Card)', 'desc' => 'Clear copy of Aadhaar or Voter Card', 'required' => true],
            'doc2' => ['num' => 2, 'name' => 'Proof of Address (Aadhaar / Electricity Bill / Bank Passbook)', 'desc' => 'Residential address proof', 'required' => true],
            'doc3' => ['num' => 3, 'name' => 'Proof of Date of Birth (Aadhaar / Birth Certificate / 10th Admit Card)', 'desc' => 'DOB proof document', 'required' => true],
            'doc4' => ['num' => 4, 'name' => 'Recent Passport Size Color Photograph', 'desc' => 'Clear photo with white background', 'required' => true],
            'doc5' => ['num' => 5, 'name' => 'Signature Specimen / Thumb Impression', 'desc' => 'Signature on white blank paper', 'required' => false],
        ];
    }

    // Default general citizen service documents
    return [
        'doc1' => ['num' => 1, 'name' => 'Identity Proof (Aadhaar / Voter ID)', 'desc' => 'Clear copy of official ID', 'required' => true],
        'doc2' => ['num' => 2, 'name' => 'Address Proof (Electricity / Ration / Passbook)', 'desc' => 'Valid residential proof', 'required' => true],
        'doc3' => ['num' => 3, 'name' => 'Passport Size Photograph', 'desc' => 'Applicant photograph', 'required' => false],
        'doc4' => ['num' => 4, 'name' => 'Supporting / Category Proof Document', 'desc' => 'Any related application support document', 'required' => false],
    ];
}

/**
 * Dispatch real SMS OTP to citizen mobile number
 * Supports standard HTTP SMS gateways (Fast2SMS, Textlocal, etc.)
 */
function send_mobile_otp($mobile, $otp) {
    global $pdo;

    // Clean mobile number
    $cleanMobile = preg_replace('/[^0-9]/', '', $mobile);
    if (strlen($cleanMobile) === 12 && substr($cleanMobile, 0, 2) === '91') {
        $cleanMobile = substr($cleanMobile, 2);
    }

    // Check database settings first, then constants, then environment
    $smsApiKey = '';
    $provider = 'fast2sms';
    try {
        if ($pdo) {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('sms_gateway_api_key', 'sms_gateway_provider')");
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!empty($settings['sms_gateway_api_key'])) {
                $smsApiKey = trim($settings['sms_gateway_api_key']);
            }
            if (!empty($settings['sms_gateway_provider'])) {
                $provider = trim($settings['sms_gateway_provider']);
            }
        }
    } catch (Exception $e) {
        // Fallback
    }

    if (empty($smsApiKey)) {
        $smsApiKey = defined('SMS_GATEWAY_API_KEY') ? trim(SMS_GATEWAY_API_KEY) : '';
    }
    if (empty($smsApiKey)) {
        $smsApiKey = getenv('SMS_API_KEY') ?: '';
    }
    
    // Log dispatch attempt for administrative audit
    $logDir = __DIR__ . '/../uploads/';
    $statusText = !empty($smsApiKey) ? "Attempting real SMS delivery via $provider" : "No SMS Gateway API Key configured (waiting for key)";
    $logEntry = date('Y-m-d H:i:s') . " | Mobile: +91 $cleanMobile | Code: $otp | Status: $statusText\n";
    @file_put_contents($logDir . 'otp_log.txt', $logEntry, FILE_APPEND);

    // If API Key is configured, attempt real HTTP delivery
    if (!empty($smsApiKey) && $smsApiKey !== 'YOUR_API_KEY_HERE') {
        if (function_exists('curl_init')) {
            $curl = curl_init();
            
            // Primary: Fast2SMS Quick SMS / OTP bulkV2 route
            $postData = [
                "variables_values" => (string)$otp,
                "route" => "otp",
                "numbers" => (string)$cleanMobile
            ];

            curl_setopt_array($curl, [
                CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => "",
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => false, // Ensure local SSL bundle doesn't block local XAMPP requests
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => "POST",
                CURLOPT_POSTFIELDS => json_encode($postData),
                CURLOPT_HTTPHEADER => [
                    "authorization: " . $smsApiKey,
                    "accept: */*",
                    "cache-control: no-cache",
                    "content-type: application/json"
                ],
            ]);

            $response = curl_exec($curl);
            $err = curl_error($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);

            // Log raw response for debugging
            @file_put_contents($logDir . 'otp_log.txt', date('Y-m-d H:i:s') . " | Fast2SMS HTTP $httpCode Response: " . ($err ? "cURL Error: $err" : $response) . "\n", FILE_APPEND);

            if (!$err && !empty($response)) {
                $json = json_decode($response, true);
                if (isset($json['return']) && $json['return'] === true) {
                    @file_put_contents($logDir . 'otp_log.txt', date('Y-m-d H:i:s') . " | Real SMS Delivered Successfully to +91 $cleanMobile\n", FILE_APPEND);
                    return [
                        'success' => true,
                        'delivered' => true,
                        'provider' => 'fast2sms',
                        'message' => 'Real SMS sent to +91 ' . $cleanMobile
                    ];
                } else {
                    $errorMsg = is_array($json['message'] ?? null) ? implode(', ', $json['message']) : ($json['message'] ?? 'Fast2SMS returned an error');
                    return [
                        'success' => false,
                        'delivered' => false,
                        'provider' => 'fast2sms',
                        'message' => $errorMsg
                    ];
                }
            } else {
                return [
                    'success' => false,
                    'delivered' => false,
                    'provider' => 'fast2sms',
                    'message' => 'Connection error to Fast2SMS: ' . ($err ?: 'No response')
                ];
            }
        }
    }

    // No API key configured yet
    return [
        'success' => false, 
        'delivered' => false,
        'has_api_key' => false,
        'message' => 'Fast2SMS API Key not configured yet. Please add your key in Admin SMS Settings or config/database.php.',
        'mobile' => $cleanMobile
    ];
}

/**
 * Global Portal Developer & Copyright Footer HTML
 */
function portal_footer_html($isAdmin = false) {
    $year = date('Y');
    $subTitle = $isAdmin ? 'Official Administration Console' : 'Citizen Facilitation & Digital Services Portal';
    return '<footer style="margin-top: auto; padding: 25px 0; background: #0f172a; text-align: center; color: #94a3b8; font-size: 13px; line-height: 1.8;" class="site-footer">
    <div class="container">
        <div>© ' . $year . ' Digital Sewa Assam • ' . $subTitle . '</div>
        <div style="margin-top: 8px; font-size: 12px; color: #cbd5e1; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 8px;">
            Developed by - <b style="color: #38bdf8;">Nilim Kumar Gogoi</b> &nbsp;|&nbsp; 
            Portfolio: <a href="https://nilimkrgogoi.github.io/Nilim_Portfolio/" target="_blank" rel="noopener noreferrer" style="color: #67e8f9; text-decoration: underline;">https://nilimkrgogoi.github.io/Nilim_Portfolio/</a> &nbsp;|&nbsp; 
            Email: <a href="mailto:nilimkumargogoi03@gmail.com" style="color: #67e8f9; text-decoration: underline;">nilimkumargogoi03@gmail.com</a>
        </div>
    </div>
</footer>';
}
?>
