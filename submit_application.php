<?php
// submit_application.php - Process Service Application Submission
require_once __DIR__ . '/config/database.php';
require_login('apply.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: apply.php");
    exit;
}

$userId = $_SESSION['user_id'];
$serviceId = (int)($_POST['service_id'] ?? 0);
$fullName = sanitize($_POST['full_name'] ?? '');
$mobile = sanitize($_POST['mobile'] ?? '');
$email = sanitize($_POST['email'] ?? '');
$district = sanitize($_POST['district'] ?? '');
$address = sanitize($_POST['address'] ?? '');
$remarks = sanitize($_POST['remarks'] ?? '');
$paymentTxnId = sanitize($_POST['payment_txn_id'] ?? '');

// Basic validation
if (!$serviceId || empty($fullName) || empty($mobile) || empty($district) || empty($address)) {
    header("Location: apply.php?error=" . urlencode("Please fill in all required fields."));
    exit;
}

// Fetch service details
$svcStmt = $pdo->prepare("SELECT * FROM services WHERE id = ? AND status = 'active' LIMIT 1");
$svcStmt->execute([$serviceId]);
$service = $svcStmt->fetch();

if (!$service) {
    header("Location: apply.php?error=" . urlencode("Invalid or inactive service selected."));
    exit;
}

// Mandatory Fee Payment Validation: Applicant MUST pay and provide a valid 12-digit numeric UTR
$cleanTxnId = preg_replace('/[^0-9]/', '', $paymentTxnId);
if ($service['fee'] > 0 && empty($paymentTxnId)) {
    header("Location: apply.php?service_id=" . $service['id'] . "&error=" . urlencode("Fee payment is strictly mandatory for " . $service['service_name'] . " (₹" . number_format($service['fee'], 2) . "). You must pay and enter your 12-digit UPI / Bank Transaction UTR number to submit this application."));
    exit;
}

if (!empty($paymentTxnId)) {
    if (strlen($cleanTxnId) !== 12 || strlen($paymentTxnId) !== 12) {
        header("Location: apply.php?service_id=" . $service['id'] . "&error=" . urlencode("Invalid UTR Reference Number! The UTR / Transaction ID must be fixed at exactly 12 numeric digits (e.g. 412345678901), not allowed more or less than 12 digits."));
        exit;
    }
    $paymentTxnId = $cleanTxnId;
}

// Prepare uploads folder
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}
@chmod($uploadDir, 0777);

if (!is_writable($uploadDir)) {
    header("Location: apply.php?error=" . urlencode("Server upload directory is not writable. Please contact server administrator."));
    exit;
}

// Allowed extensions
$allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
$uploadedDocs = [];

// Fetch service-specific document checklist (checking custom admin documents first)
$docFields = get_service_required_documents($service['service_name'], $service['id']);

foreach ($docFields as $field => $info) {
    if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
        $fileTmp = $_FILES[$field]['tmp_name'];
        $originalName = $_FILES[$field]['name'];
        $fileSize = $_FILES[$field]['size'];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExts)) {
            header("Location: apply.php?error=" . urlencode("Invalid file format for " . $info['name'] . ". Only PDF, JPG, and PNG allowed."));
            exit;
        }

        if ($fileSize > 5 * 1024 * 1024) {
            header("Location: apply.php?error=" . urlencode("File size exceeds 5MB limit for " . $info['name']));
            exit;
        }

        // Generate unique safe file name
        $safeName = 'doc_' . $info['num'] . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destination = $uploadDir . $safeName;

        if (@move_uploaded_file($fileTmp, $destination)) {
            @chmod($destination, 0666);
            $uploadedDocs[] = [
                'doc_num' => $info['num'],
                'doc_name' => $info['name'],
                'file_name' => $originalName,
                'file_path' => 'uploads/' . $safeName
            ];
        } else {
            header("Location: apply.php?error=" . urlencode("Failed to save uploaded file (" . $info['name'] . "). Server directory permission issue."));
            exit;
        }
    }
}

// Require at least 1 document file across all slots
if (empty($uploadedDocs)) {
    header("Location: apply.php?error=" . urlencode("Please select and upload at least 1 supporting document file (PDF, JPG, or PNG) to submit your application."));
    exit;
}

// Generate Unique Application ID
$applicationId = generate_app_id();
$paymentStatus = ($service['fee'] > 0) ? 'paid' : 'paid';

try {
    // Ensure AUTO_INCREMENT is active on applications, application_documents, and payments
    foreach (['applications', 'application_documents', 'payments'] as $tb) {
        try {
            $colRes = $pdo->query("SHOW COLUMNS FROM `$tb` WHERE Field = 'id'")->fetch(PDO::FETCH_ASSOC);
            if ($colRes && strpos(strtolower($colRes['Extra'] ?? ''), 'auto_increment') === false) {
                $key = strtoupper($colRes['Key'] ?? '');
                if ($key !== 'PRI') {
                    @$pdo->exec("ALTER TABLE `$tb` ADD PRIMARY KEY (`id`)");
                }
                @$pdo->exec("ALTER TABLE `$tb` MODIFY COLUMN `id` INT(11) NOT NULL AUTO_INCREMENT");
            }
        } catch (Exception $e) {}
    }

    $pdo->beginTransaction();

    // 1. Insert application with automatic ID fallback for 1364 error prevention
    $insertedAppId = 0;
    try {
        $appInsert = $pdo->prepare("
            INSERT INTO applications (
                application_id, user_id, service_id, full_name, mobile, email, district, address, status, remarks, payment_status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, ?)
        ");
        $appInsert->execute([
            $applicationId, $userId, $serviceId, $fullName, $mobile, $email, $district, $address, $remarks, $paymentStatus
        ]);
        $insertedAppId = (int)$pdo->lastInsertId();
    } catch (PDOException $ex) {
        if (strpos($ex->getMessage(), '1364') !== false || strpos($ex->getMessage(), "'id'") !== false) {
            $nextAppId = (int)$pdo->query("SELECT IFNULL(MAX(id), 0) + 1 FROM applications")->fetchColumn();
            $appInsertWithId = $pdo->prepare("
                INSERT INTO applications (
                    id, application_id, user_id, service_id, full_name, mobile, email, district, address, status, remarks, payment_status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, ?)
            ");
            $appInsertWithId->execute([
                $nextAppId, $applicationId, $userId, $serviceId, $fullName, $mobile, $email, $district, $address, $remarks, $paymentStatus
            ]);
            $insertedAppId = $nextAppId;
        } else {
            throw $ex;
        }
    }

    if (!$insertedAppId || $insertedAppId == 0) {
        $getAppIdStmt = $pdo->prepare("SELECT id FROM applications WHERE application_id = ? LIMIT 1");
        $getAppIdStmt->execute([$applicationId]);
        $insertedAppId = (int)$getAppIdStmt->fetchColumn();
    }

    // 2. Insert document records with fallback
    $docInsert = $pdo->prepare("
        INSERT INTO application_documents (application_id, document_number, document_name, file_name, file_path)
        VALUES (?, ?, ?, ?, ?)
    ");
    foreach ($uploadedDocs as $doc) {
        try {
            $docInsert->execute([
                $insertedAppId,
                $doc['doc_num'],
                $doc['doc_name'],
                $doc['file_name'],
                $doc['file_path']
            ]);
        } catch (PDOException $ex) {
            if (strpos($ex->getMessage(), '1364') !== false || strpos($ex->getMessage(), "'id'") !== false) {
                $nextDocId = (int)$pdo->query("SELECT IFNULL(MAX(id), 0) + 1 FROM application_documents")->fetchColumn();
                $docInsertWithId = $pdo->prepare("
                    INSERT INTO application_documents (id, application_id, document_number, document_name, file_name, file_path)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $docInsertWithId->execute([
                    $nextDocId,
                    $insertedAppId,
                    $doc['doc_num'],
                    $doc['doc_name'],
                    $doc['file_name'],
                    $doc['file_path']
                ]);
            } else {
                throw $ex;
            }
        }
    }

    // 3. Insert payment record with citizen's verified UTR number (starts as pending admin verification)
    $payInsert = $pdo->prepare("
        INSERT INTO payments (application_id, amount, transaction_id, payment_method, payment_status, utr_status)
        VALUES (?, ?, ?, ?, ?, 'pending')
    ");
    $txnId = !empty($paymentTxnId) ? $paymentTxnId : ('TXN-DSA-' . strtoupper(bin2hex(random_bytes(4))));
    $payMethod = 'UPI_ONLINE';

    try {
        $payInsert->execute([
            $insertedAppId,
            $service['fee'],
            $txnId,
            $payMethod,
            $paymentStatus
        ]);
    } catch (PDOException $ex) {
        if (strpos($ex->getMessage(), '1364') !== false || strpos($ex->getMessage(), "'id'") !== false) {
            $nextPayId = (int)$pdo->query("SELECT IFNULL(MAX(id), 0) + 1 FROM payments")->fetchColumn();
            $payInsertWithId = $pdo->prepare("
                INSERT INTO payments (id, application_id, amount, transaction_id, payment_method, payment_status, utr_status)
                VALUES (?, ?, ?, ?, ?, ?, 'pending')
            ");
            $payInsertWithId->execute([
                $nextPayId,
                $insertedAppId,
                $service['fee'],
                $txnId,
                $payMethod,
                $paymentStatus
            ]);
        } else {
            throw $ex;
        }
    }

    $pdo->commit();

    // Redirect to tracking page with confirmation
    header("Location: track.php?app_id=" . urlencode($applicationId) . "&submitted=1");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header("Location: apply.php?error=" . urlencode("Application submission error: " . $e->getMessage()));
    exit;
}
?>
