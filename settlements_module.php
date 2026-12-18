<?php
// Enable error debugging (disable in production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$settlementsDirectory = 'settlements';
$coatsOfArmsDirectory = 'coats_of_arms';
$propertiesDirectory = 'properties';

// Create directories if they don't exist
if (!file_exists($settlementsDirectory)) {
    mkdir($settlementsDirectory, 0777, true);
}
if (!file_exists($coatsOfArmsDirectory)) {
    mkdir($coatsOfArmsDirectory, 0777, true);
}

// Debug log
$debug_log = 'debug.log';
function debugLog($message) {
    global $debug_log;
    file_put_contents($debug_log, date('Y-m-d H:i:s') . ": " . $message . "\n", FILE_APPEND);
}

// Translations for terms
$statusTranslations = [
    'city' => 'Город',
    'posad' => 'Посад',
    'settlement' => 'Посёлок',
    'village' => 'Деревня'
];

$countryTranslations = [
    'nets' => 'Королевство Нэц',
    'BDR' => 'БДР',
];

// Функция для форматирования стоимости
function formatPrice($price) {
    if ($price >= 1000000) {
        return number_format($price / 1000000, 1) . ' ';
    }
    return number_format($price, 0, '', ' ') . ' ';
}

function sanitizeInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// Handle file upload for coat of arms
function handleCoatOfArmsUpload($file, $settlement_id) {
    global $coatsOfArmsDirectory;
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        debugLog("File upload error: " . $file['error']);
        return false;
    }
    $allowed_types = ['image/png', 'image/jpeg', 'image/gif'];
    if (!in_array($file['type'], $allowed_types)) {
        debugLog("Invalid file type for coat of arms: " . $file['type']);
        return false;
    }
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = $settlement_id . '_' . uniqid() . '.' . $ext;
    $destination = "$coatsOfArmsDirectory/$filename";
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return $filename;
    }
    debugLog("Failed to move uploaded file for settlement $settlement_id");
    return false;
}

// Generate unique settlement ID
function generateSettlementId() {
    global $settlementsDirectory;
    do {
        $id = 'STL' . str_pad(mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
    } while (file_exists("$settlementsDirectory/$id.json"));
    return $id;
}

// Register a new settlement
function registerSettlement($name, $former_name, $statuses, $coat_of_arms_file, $founding_date, $country, $region, $special_codes) {
    global $settlementsDirectory;
    if (empty($name) || empty($statuses) || empty($country)) {
        debugLog("Invalid data for settlement registration: name=$name, country=$country");
        return false;
    }
    $settlement_id = generateSettlementId();
    $coat_of_arms = handleCoatOfArmsUpload($coat_of_arms_file, $settlement_id);
    if ($coat_of_arms === false) {
        debugLog("Failed to upload coat of arms for settlement $settlement_id");
        return false;
    }
    $data = [
        'id' => $settlement_id,
        'name' => $name,
        'former_name' => $former_name,
        'statuses' => $statuses,
        'coat_of_arms' => $coat_of_arms,
        'founding_date' => $founding_date,
        'country' => $country,
        'region' => $region,
        'special_codes' => $special_codes
    ];
    $write_success = file_put_contents("$settlementsDirectory/$settlement_id.json", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    if ($write_success === false) {
        debugLog("Failed to register settlement $settlement_id");
        return false;
    }
    debugLog("Registered settlement $settlement_id");
    return $settlement_id;
}

// Edit a settlement
function editSettlement($id, $data, $coat_of_arms_file) {
    global $settlementsDirectory, $coatsOfArmsDirectory;
    $file = "$settlementsDirectory/$id.json";
    if (!file_exists($file)) {
        debugLog("Settlement file not found for edit: $id");
        return false;
    }
    $settlement = json_decode(file_get_contents($file), true);
    if (!$settlement) {
        debugLog("Failed to decode JSON for settlement $id");
        return false;
    }
    if (empty($data['name']) || empty($data['statuses']) || empty($data['country'])) {
        debugLog("Invalid edit data for settlement $id");
        return false;
    }
    if ($coat_of_arms_file['error'] !== UPLOAD_ERR_NO_FILE) {
        $coat_of_arms = handleCoatOfArmsUpload($coat_of_arms_file, $id);
        if ($coat_of_arms === false) {
            debugLog("Failed to upload new coat of arms for settlement $id");
            return false;
        }
        if (!empty($settlement['coat_of_arms']) && file_exists("$coatsOfArmsDirectory/{$settlement['coat_of_arms']}")) {
            unlink("$coatsOfArmsDirectory/{$settlement['coat_of_arms']}");
        }
        $data['coat_of_arms'] = $coat_of_arms;
    }
    $settlement = array_merge($settlement, array_filter($data, function($value) { return $value !== ''; }));
    $write_success = file_put_contents($file, json_encode($settlement, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    if ($write_success === false) {
        debugLog("Failed to write settlement edit for $id");
        return false;
    }
    debugLog("Edited settlement $id");
    return true;
}

// View a settlement
function viewSettlement($settlement_id) {
    global $settlementsDirectory;
    $file = "$settlementsDirectory/$settlement_id.json";
    if (file_exists($file)) {
        $settlement = json_decode(file_get_contents($file), true);
        if ($settlement) {
            return $settlement;
        }
        debugLog("Failed to decode JSON for settlement $settlement_id");
    }
    debugLog("Settlement file not found for view: $settlement_id");
    return null;
}

// List all settlements
function listAllSettlements() {
    global $settlementsDirectory;
    $settlements = [];
    foreach (glob("$settlementsDirectory/*.json") as $file) {
        $settlement = json_decode(file_get_contents($file), true);
        if ($settlement) {
            $settlements[] = $settlement;
        }
    }
    // Sort by name
    usort($settlements, function($a, $b) {
        return strcmp($a['name'], $b['name']);
    });
    return $settlements;
}

// Get properties by settlement
function getPropertiesBySettlement($settlement_id) {
    global $propertiesDirectory;
    $properties = [];
    
    if (!is_dir($propertiesDirectory)) {
        return $properties;
    }
    
    foreach (glob("$propertiesDirectory/*.json") as $file) {
        $property = json_decode(file_get_contents($file), true);
        if (isset($property['city']) && $property['city'] === $settlement_id) {
            $properties[] = $property;
        }
    }
    
    return $properties;
}

// Get settlement statistics
function getSettlementStats() {
    global $statusTranslations;
    $settlements = listAllSettlements();
    $total = count($settlements);
    $stats = array_fill_keys(array_keys($statusTranslations), 0);

    foreach ($settlements as $settlement) {
        if (!empty($settlement['statuses'])) {
            $latest_status = null;
            $latest_date = null;
            foreach ($settlement['statuses'] as $status) {
                if (empty($status['status_date'])) {
                    $latest_status = $status['status'];
                } elseif ($latest_date === null || $status['status_date'] > $latest_date) {
                    $latest_date = $status['status_date'];
                    $latest_status = $status['status'];
                }
            }
            if ($latest_status && isset($stats[$latest_status])) {
                $stats[$latest_status]++;
            }
        }
    }

    return ['total' => $total, 'by_status' => $stats];
}

// Get full settlement statistics for view
function getSettlementFullStats($settlement_id) {
    $settlement = viewSettlement($settlement_id);
    if (!$settlement) {
        return null;
    }
    
    $current_status = null;
    $current_status_date = null;
    $status_history = [];
    
    if (!empty($settlement['statuses'])) {
        $statuses = $settlement['statuses'];
        usort($statuses, function($a, $b) {
            if (empty($a['status_date']) && empty($b['status_date'])) return 0;
            if (empty($a['status_date'])) return 1;
            if (empty($b['status_date'])) return -1;
            return strtotime($b['status_date']) - strtotime($a['status_date']);
        });
        
        $current_status = $statuses[0]['status'];
        $current_status_date = $statuses[0]['status_date'] ?? 'Не указана';
        $status_history = $statuses;
    }
    
    $properties = getPropertiesBySettlement($settlement_id);
    
    $properties_count = count($properties);
    $properties_total_value = 0;
    $properties_total_area = 0;
    $properties_by_type = [];
    
    foreach ($properties as $property) {
        $value = floatval($property['total_cost'] ?? 0);
        $area = floatval($property['area'] ?? 0);
        $properties_total_value += $value;
        $properties_total_area += $area;
        
        $type = $property['type'] ?? 'Не указан';
        if (!isset($properties_by_type[$type])) {
            $properties_by_type[$type] = 0;
        }
        $properties_by_type[$type]++;
    }
    
    return [
        'settlement' => $settlement,
        'current_status' => $current_status,
        'current_status_date' => $current_status_date,
        'status_history' => $status_history,
        'status_name' => $current_status ? ($statusTranslations[$current_status] ?? $current_status) : 'Не указан',
        'country_name' => $countryTranslations[$settlement['country']] ?? $settlement['country'],
        'properties' => $properties,
        'properties_count' => $properties_count,
        'properties_total_value' => $properties_total_value,
        'properties_total_area' => $properties_total_area,
        'properties_by_type' => $properties_by_type
    ];
}

// Search settlements
function searchSettlement($name, $status, $country) {
    global $settlementsDirectory;
    $settlements = [];
    $name = trim($name);
    $status = trim($status);
    $country = trim($country);
    foreach (glob("$settlementsDirectory/*.json") as $file) {
        $settlement = json_decode(file_get_contents($file), true);
        if (!$settlement) {
            continue;
        }
        $matches = true;
        if ($name !== '' && stripos($settlement['name'], $name) === false) {
            $matches = false;
        }
        if ($status !== '') {
            $status_found = false;
            foreach ($settlement['statuses'] as $s) {
                if ($s['status'] === $status) {
                    $status_found = true;
                    break;
                }
            }
            if (!$status_found) {
                $matches = false;
            }
        }
        if ($country !== '' && $settlement['country'] !== $country) {
            $matches = false;
        }
        if ($matches) {
            $settlements[] = $settlement;
        }
    }
    return $settlements;
}

// Delete a settlement
function deleteSettlement($id) {
    global $settlementsDirectory, $coatsOfArmsDirectory;
    $filePath = "$settlementsDirectory/$id.json";
    if (file_exists($filePath)) {
        $settlement = json_decode(file_get_contents($filePath), true);
        if (!empty($settlement['coat_of_arms']) && file_exists("$coatsOfArmsDirectory/{$settlement['coat_of_arms']}")) {
            unlink("$coatsOfArmsDirectory/{$settlement['coat_of_arms']}");
        }
        unlink($filePath);
        debugLog("Deleted settlement $id");
        return true;
    }
    debugLog("Settlement file not found for deletion: $id");
    return false;
}

// Handle POST requests
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_GET['action'] ?? '';
    if ($action === 'register_settlement') {
        $name = sanitizeInput($_POST['name']);
        $former_name = sanitizeInput($_POST['former_name'] ?? '');
        $statuses = [];
        if (isset($_POST['statuses']) && isset($_POST['status_dates'])) {
            $status_values = array_map('sanitizeInput', $_POST['statuses']);
            $status_dates = array_map('sanitizeInput', $_POST['status_dates']);
            for ($i = 0; $i < count($status_values); $i++) {
                if (!empty($status_values[$i])) {
                    $statuses[] = [
                        'status' => $status_values[$i],
                        'status_date' => $status_dates[$i]
                    ];
                }
            }
        }
        $coat_of_arms_file = $_FILES['coat_of_arms'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        $founding_date = sanitizeInput($_POST['founding_date'] ?? '');
        $country = sanitizeInput($_POST['country']);
        $region = sanitizeInput($_POST['region'] ?? '');
        $special_codes = [];
        if (isset($_POST['special_codes_names']) && isset($_POST['special_codes_values'])) {
            $names = array_map('sanitizeInput', $_POST['special_codes_names']);
            $values = array_map('sanitizeInput', $_POST['special_codes_values']);
            for ($i = 0; $i < count($names); $i++) {
                if (!empty($names[$i]) && !empty($values[$i])) {
                    $special_codes[$names[$i]] = $values[$i];
                }
            }
        }
        $settlement_id = registerSettlement($name, $former_name, $statuses, $coat_of_arms_file, $founding_date, $country, $region, $special_codes);
        if ($settlement_id) {
            $message = "Населённый пункт успешно зарегистрирован с ID: $settlement_id";
            $message_type = 'success';
            header("Location: ?action=view_settlement&settlement_id=" . urlencode($settlement_id));
            exit;
        } else {
            $message = "Ошибка при регистрации населённого пункта.";
            $message_type = 'error';
        }
    } elseif ($action === 'edit_settlement') {
        $id = sanitizeInput($_POST['id']);
        $data = [
            'name' => sanitizeInput($_POST['name'] ?? ''),
            'former_name' => sanitizeInput($_POST['former_name'] ?? ''),
            'statuses' => [],
            'founding_date' => sanitizeInput($_POST['founding_date'] ?? ''),
            'country' => sanitizeInput($_POST['country'] ?? ''),
            'region' => sanitizeInput($_POST['region'] ?? ''),
            'special_codes' => []
        ];
        if (isset($_POST['statuses']) && isset($_POST['status_dates'])) {
            $status_values = array_map('sanitizeInput', $_POST['statuses']);
            $status_dates = array_map('sanitizeInput', $_POST['status_dates']);
            for ($i = 0; $i < count($status_values); $i++) {
                if (!empty($status_values[$i])) {
                    $data['statuses'][] = [
                        'status' => $status_values[$i],
                        'status_date' => $status_dates[$i]
                    ];
                }
            }
        }
        if (isset($_POST['special_codes_names']) && isset($_POST['special_codes_values'])) {
            $names = array_map('sanitizeInput', $_POST['special_codes_names']);
            $values = array_map('sanitizeInput', $_POST['special_codes_values']);
            for ($i = 0; $i < count($names); $i++) {
                if (!empty($names[$i]) && !empty($values[$i])) {
                    $data['special_codes'][$names[$i]] = $values[$i];
                }
            }
        }
        $coat_of_arms_file = $_FILES['coat_of_arms'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        if (editSettlement($id, $data, $coat_of_arms_file)) {
            $message = "Данные населённого пункта с ID $id успешно обновлены.";
            $message_type = 'success';
            header("Location: ?action=view_settlement&settlement_id=" . urlencode($id));
            exit;
        } else {
            $message = "Ошибка при редактировании. Населённый пункт с ID $id не найден.";
            $message_type = 'error';
        }
    } elseif ($action === 'delete_settlement') {
        $id = sanitizeInput($_POST['settlement_id']);
        if (deleteSettlement($id)) {
            $message = "Населённый пункт с ID $id успешно удалён.";
            $message_type = 'success';
            header("Location: ?action=list_settlements");
            exit;
        } else {
            $message = "Ошибка при удалении. Населённый пункт с ID $id не найден.";
            $message_type = 'error';
        }
    }
}

// Determine current action
$action = $_GET['action'] ?? 'list';
$settlements = listAllSettlements();
$stats = getSettlementStats();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRS · Управление населёнными пунктами</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400;14..32,500;14..32,600;14..32,700&display=swap" rel="stylesheet">
    <style>
        /* Inline SVG icons (Feather-style) */
        .ico {
            display: inline-block;
            width: 1em;
            height: 1em;
            vertical-align: -0.125em;
            flex-shrink: 0;
            opacity: 0.9;
        }
        h1 .ico, h2 .ico, h3 .ico { opacity: 0.75; margin-right: 4px; }
        button .ico, a .ico { opacity: 0.85; }
        .stat-icon .ico { width: 32px; height: 32px; }
        .logo-icon .ico { width: 22px; height: 22px; }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #f5f7fb;
            color: #1e293b;
            line-height: 1.5;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
        }

        /* Header */
        .header {
            background: white;
            border-bottom: 1px solid #e9edf2;
            padding: 16px 0;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .logo-area {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logo-icon {
            width: 40px;
            height: 40px;
            background: #1a4d8c;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 20px;
        }

        .logo-text {
            font-size: 22px;
            font-weight: 700;
            color: #1a4d8c;
            letter-spacing: -0.3px;
        }

        .logo-text span {
            font-weight: 400;
            color: #64748b;
            font-size: 16px;
            margin-left: 8px;
        }

        .nav-links {
            display: flex;
            gap: 8px;
        }

        .nav-link {
            padding: 8px 16px;
            color: #1e293b;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            border-radius: 8px;
            transition: all 0.2s;
        }

        .nav-link:hover {
            background: #f1f5f9;
            color: #1a4d8c;
        }

        .nav-link.active {
            background: #1a4d8c;
            color: white;
        }

        .nav-link.back-home {
            background: #f1f5f9;
            color: #1e293b;
            margin-left: 8px;
        }

        .nav-link.back-home:hover {
            background: #e2e8f0;
        }

        /* Hero Section */
        .hero {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 24px;
            padding: 40px 48px;
            margin: 32px 0;
            border: 1px solid #e9edf2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 24px;
        }

        .hero-content h1 {
            font-size: 32px;
            font-weight: 700;
            color: #0f2b4b;
            margin-bottom: 8px;
        }

        .hero-content p {
            font-size: 16px;
            color: #475569;
        }

        .stats-grid {
            display: flex;
            gap: 24px;
            background: white;
            padding: 20px 32px;
            border-radius: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.02);
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: #1a4d8c;
            line-height: 1.2;
        }

        .stat-label {
            font-size: 13px;
            color: #64748b;
        }

        /* Cards Grid */
        .section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 32px 0 20px;
        }

        .section-title {
            font-size: 24px;
            font-weight: 700;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .section-title:after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e9edf2;
            margin-left: 16px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            gap: 8px;
        }

        .btn-primary {
            background: #1a4d8c;
            color: white;
        }

        .btn-primary:hover {
            background: #0f3a6b;
        }

        .btn-outline {
            background: white;
            color: #1a4d8c;
            border: 1px solid #cbd5e1;
        }

        .btn-outline:hover {
            background: #f8fafc;
            border-color: #1a4d8c;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 13px;
        }

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-success:hover {
            background: #059669;
        }

        .btn-info {
            background: #3b82f6;
            color: white;
        }

        .btn-info:hover {
            background: #2563eb;
        }

        .btn-warning {
            background: #f59e0b;
            color: white;
        }

        .btn-warning:hover {
            background: #d97706;
        }

        /* Settlement Grid */
        .settlement-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin: 24px 0;
        }

        .settlement-card {
            background: white;
            border-radius: 20px;
            border: 1px solid #e9edf2;
            overflow: hidden;
            transition: all 0.2s;
        }

        .settlement-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px -8px rgba(26, 77, 140, 0.15);
            border-color: #1a4d8c;
        }

        .card-header {
            padding: 20px;
            background: linear-gradient(to right, #f8fafc, #ffffff);
            border-bottom: 1px solid #e9edf2;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .settlement-icon {
            width: 48px;
            height: 48px;
            background: #f0f4fa;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: #1a4d8c;
            overflow: hidden;
        }

        .settlement-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 16px;
        }

        .settlement-main h3 {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .settlement-id {
            font-size: 13px;
            color: #64748b;
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 12px;
            display: inline-block;
        }

        .card-body {
            padding: 20px;
        }

        .info-row {
            display: flex;
            margin-bottom: 12px;
            font-size: 14px;
        }

        .info-label {
            width: 120px;
            color: #64748b;
        }

        .info-value {
            flex: 1;
            color: #1e293b;
            font-weight: 500;
        }

        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            background: #e9edf2;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            color: #1e293b;
        }

        .status-badge.city {
            background: #dbeafe;
            color: #1e40af;
        }

        .status-badge.posad {
            background: #fed7aa;
            color: #92400e;
        }

        .status-badge.settlement {
            background: #d1fae5;
            color: #065f46;
        }

        .status-badge.village {
            background: #e9d5ff;
            color: #6b21a8;
        }

        .coat-of-arms-thumb {
            width: 40px;
            height: 40px;
            object-fit: contain;
            border-radius: 8px;
            background: #f8fafc;
            border: 1px solid #e9edf2;
        }

        .property-stats {
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px dashed #e9edf2;
            display: flex;
            gap: 16px;
            font-size: 13px;
        }

        .property-stat-item {
            display: flex;
            align-items: center;
            gap: 4px;
            color: #64748b;
        }

        .property-stat-item strong {
            color: #1a4d8c;
            font-size: 14px;
        }

        .card-footer {
            padding: 16px 20px;
            background: #f8fafc;
            border-top: 1px solid #e9edf2;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        /* Form Styles */
        .form-container {
            background: white;
            border-radius: 24px;
            padding: 32px;
            border: 1px solid #e9edf2;
            margin: 24px 0;
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
        }

        .form-title {
            font-size: 24px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e9edf2;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group.full-width {
            grid-column: span 2;
        }

        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #334155;
            margin-bottom: 6px;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            font-size: 15px;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            transition: all 0.2s;
            font-family: 'Inter', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: #1a4d8c;
            box-shadow: 0 0 0 3px rgba(26, 77, 140, 0.1);
        }

        .form-control:disabled {
            background: #f1f5f9;
            color: #64748b;
        }

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23334155' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .btn-submit {
            background: #1a4d8c;
            color: white;
            padding: 14px 28px;
            font-size: 16px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
            width: 100%;
        }

        .btn-submit:hover {
            background: #0f3a6b;
        }

        /* Status group */
        .status-group {
            display: flex;
            gap: 12px;
            margin-bottom: 12px;
            align-items: center;
        }

        .status-group select,
        .status-group input {
            flex: 1;
        }

        .remove-btn {
            background: #ef4444;
            color: white;
            border: none;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s;
        }

        .remove-btn:hover {
            background: #dc2626;
        }

        .add-btn {
            background: #10b981;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background 0.2s;
        }

        .add-btn:hover {
            background: #059669;
        }

        /* Special code group */
        .special-code-group {
            display: flex;
            gap: 12px;
            margin-bottom: 12px;
            align-items: center;
        }

        .special-code-group input {
            flex: 1;
        }

        /* Search */
        .search-box {
            display: flex;
            gap: 12px;
            margin: 24px 0;
        }

        .search-input {
            flex: 1;
            padding: 12px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            font-size: 15px;
        }

        /* Alerts */
        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin: 20px 0;
            font-size: 15px;
        }

        .alert-success {
            background: #e6f7e6;
            color: #0a5d0a;
            border-left: 4px solid #2e7d32;
        }

        .alert-error {
            background: #fee9e7;
            color: #b91c1c;
            border-left: 4px solid #dc2626;
        }

        .alert-info {
            background: #dbeafe;
            color: #1e3a8a;
            border-left: 4px solid #2563eb;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            padding: 32px;
            max-width: 500px;
            width: 90%;
        }

        .modal-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 16px;
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            margin-top: 24px;
        }

        /* Settlement View Styles */
        .settlement-view-container {
            background: white;
            border-radius: 24px;
            border: 1px solid #e9edf2;
            overflow: hidden;
            margin: 24px 0;
        }

        .settlement-view-header {
            background: linear-gradient(135deg, #1a4d8c, #0f3a6b);
            color: white;
            padding: 32px;
            display: flex;
            align-items: center;
            gap: 24px;
            flex-wrap: wrap;
        }

        .settlement-view-icon {
            width: 80px;
            height: 80px;
            background: rgba(255,255,255,0.2);
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            overflow: hidden;
        }

        .settlement-view-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .settlement-view-title h1 {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .settlement-view-title p {
            font-size: 16px;
            opacity: 0.9;
        }

        .settlement-view-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            padding: 24px;
            background: #f8fafc;
            border-bottom: 1px solid #e9edf2;
        }

        .settlement-stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e9edf2;
        }

        .settlement-stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1a4d8c;
            margin-bottom: 4px;
        }

        .settlement-stat-label {
            font-size: 14px;
            color: #64748b;
        }

        .settlement-view-section {
            padding: 32px;
            border-bottom: 1px solid #e9edf2;
        }

        .settlement-view-section:last-child {
            border-bottom: none;
        }

        .settlement-view-section h2 {
            font-size: 20px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .info-item-label {
            font-size: 13px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-item-value {
            font-size: 16px;
            font-weight: 500;
            color: #1e293b;
        }

        .coat-of-arms-display {
            max-width: 200px;
            border-radius: 12px;
            border: 2px solid #e9edf2;
            padding: 8px;
            background: white;
        }

        .coat-of-arms-display img {
            width: 100%;
            height: auto;
            border-radius: 8px;
        }

        .status-timeline {
            margin-top: 16px;
        }

        .timeline-item {
            display: flex;
            gap: 16px;
            padding: 12px 0;
            border-bottom: 1px solid #e9edf2;
        }

        .timeline-item:last-child {
            border-bottom: none;
        }

        .timeline-date {
            min-width: 120px;
            color: #64748b;
            font-weight: 500;
        }

        .timeline-status {
            font-weight: 600;
        }

        .special-codes-list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }

        .code-item {
            background: #f8fafc;
            border-radius: 12px;
            padding: 16px;
            border-left: 3px solid #1a4d8c;
        }

        .code-name {
            font-size: 13px;
            color: #64748b;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .code-value {
            font-size: 16px;
            font-weight: 600;
            color: #1e293b;
        }

        .property-card-small {
            background: #f8fafc;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
            border: 1px solid #e9edf2;
        }

        .property-card-small:last-child {
            margin-bottom: 0;
        }

        .property-card-small-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }

        .property-card-small-title {
            font-weight: 600;
            color: #1e293b;
        }

        .property-card-small-price {
            color: #1a4d8c;
            font-weight: 700;
        }

        .property-card-small-details {
            display: flex;
            gap: 16px;
            font-size: 13px;
            color: #64748b;
        }

        /* Footer */
        .footer {
            margin-top: 60px;
            padding: 24px 0;
            border-top: 1px solid #e9edf2;
            font-size: 13px;
            color: #64748b;
            text-align: center;
        }

        .back-button {
            margin: 20px 0;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            .form-group.full-width {
                grid-column: span 1;
            }
            .settlement-grid {
                grid-template-columns: 1fr;
            }
            .hero {
                padding: 24px;
            }
            .stats-grid {
                width: 100%;
                justify-content: space-around;
            }
            .settlement-view-header {
                flex-direction: column;
                text-align: center;
            }
            .status-group {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container header-content">
            <div class="logo-area">
                <div class="logo-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg></div>
                <div class="logo-text">Settlements <span>· Реестр населённых пунктов</span></div>
            </div>
            <div class="nav-links">
                <a href="?action=list" class="nav-link <?php echo $action === 'list' ? 'active' : ''; ?>">Список</a>
                <a href="?action=register_settlement" class="nav-link <?php echo $action === 'register_settlement' ? 'active' : ''; ?>">Регистрация</a>
                <a href="?action=search_settlement" class="nav-link <?php echo $action === 'search_settlement' ? 'active' : ''; ?>">Поиск</a>
                <a href="index.php" class="nav-link back-home">← На главную CRS</a>
            </div>
        </div>
    </div>

    <div class="container">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?>"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $message_type === "error" ? '<path d="M18 6 6 18"/><path d="M6 6l12 12"/>' : '<path d="M20 6 9 17l-5-5"/>'; ?></svg><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if ($action === 'list'): ?>
            <!-- Hero Section -->
            <div class="hero">
                <div class="hero-content">
                    <h1>Реестр населённых пунктов</h1>
                    <p>Управление городами, посадами, посёлками и деревнями Королевства Нэц</p>
                </div>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $stats['total']; ?></div>
                        <div class="stat-label">Всего населённых пунктов</div>
                    </div>
                </div>
            </div>

            <div class="section-header">
                <h2 class="section-title">Зарегистрированные населённые пункты</h2>
                <a href="?action=register_settlement" class="btn btn-primary"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Регистрация нового</a>
            </div>

            <?php if (empty($settlements)): ?>
                <div style="text-align: center; padding: 60px; background: white; border-radius: 24px; border: 1px solid #e9edf2;">
                    <div style="margin-bottom: 16px; color: #94a3b8;"><svg class="ico" style="width: 48px; height: 48px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg></div>
                    <h3 style="margin-bottom: 8px;">Нет зарегистрированных населённых пунктов</h3>
                    <p style="color: #64748b; margin-bottom: 24px;">Начните с регистрации первого населённого пункта</p>
                    <a href="?action=register_settlement" class="btn btn-primary">Зарегистрировать</a>
                </div>
            <?php else: ?>
                <div class="settlement-grid">
                    <?php foreach ($settlements as $s): 
                        // Get current status
                        $current_status = null;
                        $latest_date = null;
                        foreach ($s['statuses'] as $status) {
                            if (empty($status['status_date'])) {
                                $current_status = $status['status'];
                            } elseif ($latest_date === null || $status['status_date'] > $latest_date) {
                                $latest_date = $status['status_date'];
                                $current_status = $status['status'];
                            }
                        }
                        $status_name = $current_status ? ($statusTranslations[$current_status] ?? $current_status) : 'Не указан';
                        $status_class = $current_status ?? '';
                        
                        // Определяем иконку для статуса
                        $status_icons = [
                            'city' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>',
                            'posad' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/><path d="M17 9V5h3v4"/></svg>',
                            'settlement' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg>',
                            'village' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg>'
                        ];
                        $status_icon = $status_icons[$current_status] ?? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg>';
                        
                        // Получаем статистику недвижимости
                        $properties = getPropertiesBySettlement($s['id']);
                        $properties_count = count($properties);
                        $properties_value = 0;
                        foreach ($properties as $p) {
                            $properties_value += floatval($p['total_cost'] ?? 0);
                        }
                    ?>
                        <div class="settlement-card">
                            <div class="card-header">
                                <div class="settlement-icon">
                                    <?php if (!empty($s['coat_of_arms']) && file_exists($coatsOfArmsDirectory . '/' . $s['coat_of_arms'])): ?>
                                        <img src="<?php echo htmlspecialchars($coatsOfArmsDirectory . '/' . $s['coat_of_arms']); ?>" alt="Герб <?php echo htmlspecialchars($s['name']); ?>">
                                    <?php else: ?>
                                        <?php echo $status_icon; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="settlement-main">
                                    <h3><?php echo htmlspecialchars($s['name']); ?></h3>
                                    <span class="settlement-id"><?php echo $s['id']; ?></span>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="info-row">
                                    <span class="info-label">Статус</span>
                                    <span class="info-value">
                                        <span class="status-badge <?php echo $status_class; ?>">
                                            <?php echo $status_name; ?>
                                        </span>
                                    </span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Прежнее название</span>
                                    <span class="info-value"><?php echo htmlspecialchars($s['former_name'] ?: '—'); ?></span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Страна</span>
                                    <span class="info-value"><?php echo $countryTranslations[$s['country']] ?? $s['country']; ?></span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Субъект</span>
                                    <span class="info-value"><?php echo htmlspecialchars($s['region'] ?: '—'); ?></span>
                                </div>
                                
                                <!-- Статистика недвижимости -->
                                <div class="property-stats">
                                    <div class="property-stat-item">
                                        <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></span>
                                        <strong><?php echo $properties_count; ?></strong>
                                        <span>объектов</span>
                                    </div>
                                    <?php if ($properties_value > 0): ?>
                                    <div class="property-stat-item">
                                        <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M14.5 8.5c-.7-.9-1.6-1.3-2.6-1.3-1.6 0-2.7.9-2.7 2.1 0 2.9 5.8 1.5 5.8 4.6 0 1.4-1.3 2.4-3.1 2.4-1.2 0-2.3-.5-3-1.5"/><path d="M12 5.5v13"/></svg></span>
                                        <strong><?php echo formatPrice($properties_value); ?></strong>
                                        <span>чякө</span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="card-footer">
                                <div class="action-buttons">
                                    <a href="?action=view_settlement&settlement_id=<?php echo $s['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg></a>
                                    <a href="?action=edit_settlement&settlement_id=<?php echo $s['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a>
                                    <button onclick="showDeleteModal('<?php echo $s['id']; ?>', '<?php echo htmlspecialchars($s['name']); ?>')" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($action === 'view_settlement' && isset($_GET['settlement_id'])): 
            $stats = getSettlementFullStats(sanitizeInput($_GET['settlement_id']));
            $settlement = $stats ? $stats['settlement'] : null;
            if ($settlement): 
                
                // Определяем иконку для статуса
                $status_icons = [
                    'city' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>',
                    'posad' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/><path d="M17 9V5h3v4"/></svg>',
                    'settlement' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg>',
                    'village' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg>'
                ];
                $status_icon = $status_icons[$stats['current_status']] ?? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg>';
        ?>
            <div class="back-button">
                <a href="?action=list" class="btn btn-outline">← Назад к списку</a>
            </div>

            <div class="settlement-view-container">
                <!-- Header -->
                <div class="settlement-view-header">
                    <div class="settlement-view-icon">
                        <?php if (!empty($settlement['coat_of_arms']) && file_exists($coatsOfArmsDirectory . '/' . $settlement['coat_of_arms'])): ?>
                            <img src="<?php echo htmlspecialchars($coatsOfArmsDirectory . '/' . $settlement['coat_of_arms']); ?>" alt="Герб <?php echo htmlspecialchars($settlement['name']); ?>">
                        <?php else: ?>
                            <?php echo $status_icon; ?>
                        <?php endif; ?>
                    </div>
                    <div class="settlement-view-title">
                        <h1><?php echo htmlspecialchars($settlement['name']); ?></h1>
                        <p>ID: <?php echo $settlement['id']; ?></p>
                    </div>
                </div>

                <!-- Stats -->
                <div class="settlement-view-stats">
                    <div class="settlement-stat-card">
                        <div class="settlement-stat-value"><?php echo $stats['status_name']; ?></div>
                        <div class="settlement-stat-label">Текущий статус</div>
                        <?php if ($stats['current_status_date'] && $stats['current_status_date'] !== 'Не указана'): ?>
                        <div class="settlement-stat-sub">с <?php echo date('d.m.Y', strtotime($stats['current_status_date'])); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="settlement-stat-card">
                        <div class="settlement-stat-value"><?php echo $stats['properties_count']; ?></div>
                        <div class="settlement-stat-label">Объектов недвижимости</div>
                        <?php if ($stats['properties_total_value'] > 0): ?>
                        <div class="settlement-stat-sub">на сумму <?php echo formatPrice($stats['properties_total_value']); ?> чякө</div>
                        <?php endif; ?>
                    </div>
                    <div class="settlement-stat-card">
                        <div class="settlement-stat-value"><?php echo number_format($stats['properties_total_area'], 0, '', ' '); ?> м²</div>
                        <div class="settlement-stat-label">Общая площадь</div>
                    </div>
                </div>

                <!-- Основная информация -->
                <div class="settlement-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9z"/><path d="M15 4.5h2a2 2 0 0 1 2 2V20a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2h2"/><path d="M9 11.5h6"/><path d="M9 15.5h6"/></svg> Основная информация</h2>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-item-label">Наименование</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($settlement['name']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Прежнее наименование</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($settlement['former_name'] ?: '—'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Страна</span>
                            <span class="info-item-value"><?php echo $stats['country_name']; ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Субъект</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($settlement['region'] ?: '—'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Дата основания</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($settlement['founding_date'] ?: '—'); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Герб -->
                <?php if (!empty($settlement['coat_of_arms']) && file_exists($coatsOfArmsDirectory . '/' . $settlement['coat_of_arms'])): ?>
                <div class="settlement-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21a9 9 0 1 1 0-18c4.97 0 9 3.58 9 8 0 2.5-2 3.5-4 3.5h-1.5a2 2 0 0 0-1.5 3.3c.4.5.5 1.7-2 3.2z" transform="translate(0 0)"/><circle cx="7.5" cy="10.5" r=".5"/><circle cx="10.5" cy="7" r=".5"/><circle cx="14.5" cy="7.5" r=".5"/></svg> Герб</h2>
                    <div class="coat-of-arms-display">
                        <img src="<?php echo htmlspecialchars($coatsOfArmsDirectory . '/' . $settlement['coat_of_arms']); ?>" alt="Герб <?php echo htmlspecialchars($settlement['name']); ?>">
                    </div>
                </div>
                <?php endif; ?>

                <!-- История статусов -->
                <?php if (!empty($stats['status_history'])): ?>
                <div class="settlement-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg> История статусов</h2>
                    <div class="status-timeline">
                        <?php foreach ($stats['status_history'] as $status): ?>
                        <div class="timeline-item">
                            <div class="timeline-date">
                                <?php echo !empty($status['status_date']) ? date('d.m.Y', strtotime($status['status_date'])) : 'Дата не указана'; ?>
                            </div>
                            <div class="timeline-status">
                                <span class="status-badge <?php echo $status['status']; ?>">
                                    <?php echo $statusTranslations[$status['status']] ?? $status['status']; ?>
                                </span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Специальные коды -->
                <?php if (!empty($settlement['special_codes'])): ?>
                <div class="settlement-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.7-8.7"/><path d="M17 6l2.5 2.5"/><path d="M14.5 8.5 17 11"/></svg> Специальные коды</h2>
                    <div class="special-codes-list">
                        <?php foreach ($settlement['special_codes'] as $name => $value): ?>
                        <div class="code-item">
                            <div class="code-name"><?php echo htmlspecialchars($name); ?></div>
                            <div class="code-value"><?php echo htmlspecialchars($value); ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Недвижимость в населенном пункте -->
                <?php if (!empty($stats['properties'])): ?>
                <div class="settlement-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg> Недвижимость в населенном пункте</h2>
                    <div style="margin-bottom: 16px;">
                        <span class="status-badge" style="background: #1a4d8c; color: white;">Всего: <?php echo $stats['properties_count']; ?> объектов</span>
                        <span class="status-badge" style="background: #10b981; color: white;">Общая стоимость: <?php echo formatPrice($stats['properties_total_value']); ?> чякө</span>
                    </div>
                    
                    <div style="max-height: 400px; overflow-y: auto; padding-right: 8px;">
                        <?php foreach ($stats['properties'] as $property): ?>
                        <div class="property-card-small">
                            <div class="property-card-small-header">
                                <span class="property-card-small-title"><?php echo htmlspecialchars($property['name'] ?? 'Без названия'); ?></span>
                                <span class="property-card-small-price"><?php echo formatPrice($property['total_cost'] ?? 0); ?> чякө</span>
                            </div>
                            <div class="property-card-small-details">
                                <span>Тип: <?php echo htmlspecialchars($property['type'] ?? 'Не указан'); ?></span>
                                <span>Площадь: <?php echo number_format($property['area'] ?? 0, 0, '', ' '); ?> м²</span>
                                <span>ID: <?php echo $property['id']; ?></span>
                            </div>
                            <div style="margin-top: 8px; text-align: right;">
                                <a href="properties.php?action=view_property&property_id=<?php echo $property['id']; ?>" class="btn btn-outline btn-sm" target="_blank">Подробнее</a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Действия -->
                <div class="settlement-view-section" style="background: #f8fafc;">
                    <div style="display: flex; gap: 12px; justify-content: flex-end;">
                        <a href="?action=edit_settlement&settlement_id=<?php echo $settlement['id']; ?>" class="btn btn-primary"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактировать</a>
                        <button onclick="showDeleteModal('<?php echo $settlement['id']; ?>', '<?php echo htmlspecialchars($settlement['name']); ?>')" class="btn btn-outline"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg> Удалить</button>
                    </div>
                </div>
            </div>
            <?php else: ?>
                <div class="alert alert-error">Населённый пункт не найден</div>
            <?php endif; ?>

        <?php elseif ($action === 'register_settlement'): ?>
            <div class="form-container">
                <div class="form-title">Регистрация нового населённого пункта</div>
                <form action="?action=register_settlement" method="post" enctype="multipart/form-data" class="form-grid">
                    <div class="form-group full-width">
                        <label class="form-label">Наименование *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Прежнее наименование</label>
                        <input type="text" name="former_name" class="form-control">
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Статусы *</label>
                        <div id="statuses-container">
                            <div class="status-group">
                                <select name="statuses[]" class="form-control" required>
                                    <option value="">Выберите статус</option>
                                    <?php foreach ($statusTranslations as $key => $value): ?>
                                        <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($value); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="date" name="status_dates[]" class="form-control" placeholder="Дата назначения">
                                <button type="button" class="remove-btn" onclick="this.parentElement.remove()"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
                            </div>
                        </div>
                        <button type="button" class="add-btn" onclick="addStatus()">
                            <span>+</span> Добавить статус
                        </button>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Герб</label>
                        <input type="file" name="coat_of_arms" class="form-control" accept="image/png,image/jpeg,image/gif">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Дата основания</label>
                        <input type="date" name="founding_date" class="form-control">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Страна *</label>
                        <select name="country" class="form-control" required>
                            <option value="">Выберите страну</option>
                            <?php foreach ($countryTranslations as $key => $value): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($value); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Субъект</label>
                        <input type="text" name="region" class="form-control">
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Специальные коды</label>
                        <div id="special-codes-container"></div>
                        <button type="button" class="add-btn" onclick="addSpecialCode()">
                            <span>+</span> Добавить код
                        </button>
                    </div>

                    <div class="form-group full-width">
                        <button type="submit" class="btn-submit">Зарегистрировать населённый пункт</button>
                    </div>
                </form>
            </div>

        <?php elseif ($action === 'edit_settlement' && isset($_GET['settlement_id'])): 
            $settlement = viewSettlement(sanitizeInput($_GET['settlement_id']));
            if ($settlement): 
        ?>
            <div class="form-container">
                <div class="form-title">Редактирование: <?php echo htmlspecialchars($settlement['name']); ?></div>
                <form action="?action=edit_settlement" method="post" enctype="multipart/form-data" class="form-grid">
                    <input type="hidden" name="id" value="<?php echo $settlement['id']; ?>">

                    <div class="form-group full-width">
                        <label class="form-label">Наименование *</label>
                        <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($settlement['name']); ?>" required>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Прежнее наименование</label>
                        <input type="text" name="former_name" class="form-control" value="<?php echo htmlspecialchars($settlement['former_name']); ?>">
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Статусы *</label>
                        <div id="statuses-container">
                            <?php foreach ($settlement['statuses'] as $s): ?>
                            <div class="status-group">
                                <select name="statuses[]" class="form-control" required>
                                    <option value="">Выберите статус</option>
                                    <?php foreach ($statusTranslations as $key => $value): ?>
                                        <option value="<?php echo htmlspecialchars($key); ?>" <?php if ($s['status'] === $key) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($value); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="date" name="status_dates[]" class="form-control" value="<?php echo htmlspecialchars($s['status_date']); ?>">
                                <button type="button" class="remove-btn" onclick="this.parentElement.remove()"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="add-btn" onclick="addStatus()">
                            <span>+</span> Добавить статус
                        </button>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Герб</label>
                        <input type="file" name="coat_of_arms" class="form-control" accept="image/png,image/jpeg,image/gif">
                        <?php if (!empty($settlement['coat_of_arms']) && file_exists($coatsOfArmsDirectory . '/' . $settlement['coat_of_arms'])): ?>
                            <p style="margin-top: 8px; font-size: 13px; color: #64748b;">
                                Текущий герб: <img src="<?php echo htmlspecialchars($coatsOfArmsDirectory . '/' . $settlement['coat_of_arms']); ?>" alt="Герб" style="width: 50px; height: 50px; vertical-align: middle; margin-left: 8px; border-radius: 8px;">
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Дата основания</label>
                        <input type="date" name="founding_date" class="form-control" value="<?php echo htmlspecialchars($settlement['founding_date']); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Страна *</label>
                        <select name="country" class="form-control" required>
                            <option value="">Выберите страну</option>
                            <?php foreach ($countryTranslations as $key => $value): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>" <?php if ($settlement['country'] === $key) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($value); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Субъект</label>
                        <input type="text" name="region" class="form-control" value="<?php echo htmlspecialchars($settlement['region']); ?>">
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Специальные коды</label>
                        <div id="special-codes-container">
                            <?php foreach ($settlement['special_codes'] as $name => $value): ?>
                            <div class="special-code-group">
                                <input type="text" name="special_codes_names[]" class="form-control" placeholder="Название кода" value="<?php echo htmlspecialchars($name); ?>">
                                <input type="text" name="special_codes_values[]" class="form-control" placeholder="Значение кода" value="<?php echo htmlspecialchars($value); ?>">
                                <button type="button" class="remove-btn" onclick="this.parentElement.remove()"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="add-btn" onclick="addSpecialCode()">
                            <span>+</span> Добавить код
                        </button>
                    </div>

                    <div class="form-group full-width">
                        <button type="submit" class="btn-submit">Сохранить изменения</button>
                    </div>
                </form>
            </div>
            <?php else: ?>
                <div class="alert alert-error">Населённый пункт не найден</div>
            <?php endif; ?>

        <?php elseif ($action === 'search_settlement'): ?>
            <div class="form-container">
                <div class="form-title">Поиск населённых пунктов</div>
                <form method="get" class="form-grid">
                    <input type="hidden" name="action" value="search_settlement">
                    
                    <div class="form-group">
                        <label class="form-label">Наименование</label>
                        <input type="text" name="name" class="form-control" value="<?php echo isset($_GET['name']) ? htmlspecialchars($_GET['name']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Статус</label>
                        <select name="status" class="form-control">
                            <option value="">Любой статус</option>
                            <?php foreach ($statusTranslations as $key => $value): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>" <?php if (isset($_GET['status']) && $_GET['status'] === $key) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($value); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Страна</label>
                        <select name="country" class="form-control">
                            <option value="">Любая страна</option>
                            <?php foreach ($countryTranslations as $key => $value): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>" <?php if (isset($_GET['country']) && $_GET['country'] === $key) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($value); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group full-width">
                        <button type="submit" class="btn-submit">Найти</button>
                    </div>
                </form>
            </div>

            <?php if (isset($_GET['name']) || isset($_GET['status']) || isset($_GET['country'])): 
                $name = sanitizeInput($_GET['name'] ?? '');
                $status = sanitizeInput($_GET['status'] ?? '');
                $country = sanitizeInput($_GET['country'] ?? '');
                $results = searchSettlement($name, $status, $country);
            ?>
                <div style="margin-top: 24px;">
                    <h3 style="margin-bottom: 16px;">Результаты поиска (<?php echo count($results); ?>)</h3>
                    <?php if (empty($results)): ?>
                        <div class="alert alert-error">Ничего не найдено</div>
                    <?php else: ?>
                        <div class="settlement-grid">
                            <?php foreach ($results as $s): 
                                $current_status = null;
                                $latest_date = null;
                                foreach ($s['statuses'] as $st) {
                                    if (empty($st['status_date'])) {
                                        $current_status = $st['status'];
                                    } elseif ($latest_date === null || $st['status_date'] > $latest_date) {
                                        $latest_date = $st['status_date'];
                                        $current_status = $st['status'];
                                    }
                                }
                                $status_name = $current_status ? ($statusTranslations[$current_status] ?? $current_status) : 'Не указан';
                                $status_class = $current_status ?? '';
                                $status_icons = [
                                    'city' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>',
                                    'posad' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/><path d="M17 9V5h3v4"/></svg>',
                                    'settlement' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg>',
                                    'village' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg>'
                                ];
                                $status_icon = $status_icons[$current_status] ?? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg>';
                                
                                $properties = getPropertiesBySettlement($s['id']);
                                $properties_count = count($properties);
                                $properties_value = 0;
                                foreach ($properties as $p) {
                                    $properties_value += floatval($p['total_cost'] ?? 0);
                                }
                            ?>
                                <div class="settlement-card">
                                    <div class="card-header">
                                        <div class="settlement-icon">
                                            <?php if (!empty($s['coat_of_arms']) && file_exists($coatsOfArmsDirectory . '/' . $s['coat_of_arms'])): ?>
                                                <img src="<?php echo htmlspecialchars($coatsOfArmsDirectory . '/' . $s['coat_of_arms']); ?>" alt="Герб <?php echo htmlspecialchars($s['name']); ?>">
                                            <?php else: ?>
                                                <?php echo $status_icon; ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="settlement-main">
                                            <h3><?php echo htmlspecialchars($s['name']); ?></h3>
                                            <span class="settlement-id"><?php echo $s['id']; ?></span>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="info-row">
                                            <span class="info-label">Статус</span>
                                            <span class="info-value"><?php echo $status_name; ?></span>
                                        </div>
                                        <div class="info-row">
                                            <span class="info-label">Страна</span>
                                            <span class="info-value"><?php echo $countryTranslations[$s['country']] ?? $s['country']; ?></span>
                                        </div>
                                        <div class="property-stats">
                                            <div class="property-stat-item">
                                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></span>
                                                <strong><?php echo $properties_count; ?></strong>
                                                <span>объектов</span>
                                            </div>
                                            <?php if ($properties_value > 0): ?>
                                            <div class="property-stat-item">
                                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M14.5 8.5c-.7-.9-1.6-1.3-2.6-1.3-1.6 0-2.7.9-2.7 2.1 0 2.9 5.8 1.5 5.8 4.6 0 1.4-1.3 2.4-3.1 2.4-1.2 0-2.3-.5-3-1.5"/><path d="M12 5.5v13"/></svg></span>
                                                <strong><?php echo formatPrice($properties_value); ?></strong>
                                                <span>чякө</span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="card-footer">
                                        <a href="?action=view_settlement&settlement_id=<?php echo $s['id']; ?>" class="btn btn-outline btn-sm">Просмотр</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- Default to list view -->
            <?php header("Location: ?action=list"); ?>
        <?php endif; ?>

        <div class="footer">
            <p>© 2025 Citizen Registration System · Модуль управления населёнными пунктами</p>
            <p style="margin-top: 8px; font-size: 12px;">Все данные хранятся в папке "settlements"</p>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <h3 class="modal-title">Подтверждение удаления</h3>
            <p>Вы уверены, что хотите удалить населённый пункт <span id="deleteSettlementName"></span>?</p>
            <p style="color: #dc2626; font-size: 14px; margin-top: 8px;">Это действие нельзя отменить.</p>
            <form method="post" id="deleteForm">
                <input type="hidden" name="action" value="delete_settlement">
                <input type="hidden" name="settlement_id" id="deleteSettlementId">
                <div class="modal-actions">
                    <button type="button" onclick="hideDeleteModal()" class="btn btn-outline" style="flex: 1;">Отмена</button>
                    <button type="submit" class="btn btn-primary" style="flex: 1; background: #dc2626;">Удалить</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showDeleteModal(id, name) {
            document.getElementById('deleteSettlementId').value = id;
            document.getElementById('deleteSettlementName').textContent = name;
            document.getElementById('deleteModal').classList.add('active');
        }

        function hideDeleteModal() {
            document.getElementById('deleteModal').classList.remove('active');
        }

        function addStatus() {
            const container = document.getElementById('statuses-container');
            const div = document.createElement('div');
            div.className = 'status-group';
            div.innerHTML = `
                <select name="statuses[]" class="form-control" required>
                    <option value="">Выберите статус</option>
                    <?php foreach ($statusTranslations as $key => $value): ?>
                        <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($value); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="status_dates[]" class="form-control" placeholder="Дата назначения">
                <button type="button" class="remove-btn" onclick="this.parentElement.remove()"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
            `;
            container.appendChild(div);
        }

        function addSpecialCode() {
            const container = document.getElementById('special-codes-container');
            const div = document.createElement('div');
            div.className = 'special-code-group';
            div.innerHTML = `
                <input type="text" name="special_codes_names[]" class="form-control" placeholder="Название кода">
                <input type="text" name="special_codes_values[]" class="form-control" placeholder="Значение кода">
                <button type="button" class="remove-btn" onclick="this.parentElement.remove()"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
            `;
            container.appendChild(div);
        }

        // Закрытие модального окна по клику вне его
        window.onclick = function(event) {
            const modal = document.getElementById('deleteModal');
            if (event.target === modal) {
                hideDeleteModal();
            }
        }
    </script>
</body>
</html>