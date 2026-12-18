<?php
// =============================================
// Настройки директорий
// =============================================
$directory             = 'citizens';
$legalEntitiesDirectory = 'legal_entities';
$propertiesDirectory   = 'properties';
$settlementsDirectory  = 'settlements';

// =============================================
// Настройки округов
// =============================================
$districts = [
    '1' => 'Бәзирк Көлнор',
    '2' => 'Бәзирк Тепеёль',
    '3' => 'Бәзирк Рәкөскярви',
    '4' => 'Бәзирк Көшәм',
    '5' => 'Бәзирк Чһонгым',
    '6' => 'Бәзирк Пярұнград',
    '7' => 'Ломратат Дәржава',
    '8' => 'Әрсат Реёнәрың',
    '9' => 'Гөфәмат лагбөн Анваан',
    '10' => 'Кеназың Дорадор',
];

// Создаём директории, если их нет
foreach ([$directory, $legalEntitiesDirectory, $propertiesDirectory, $settlementsDirectory] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

// ────────────────────────────────────────────────
// Вспомогательные функции
// ────────────────────────────────────────────────

function sanitizeInput($data) {
    return trim($data ?? '');
}

function escapeHtml($data) {
    return htmlspecialchars($data ?? '', ENT_QUOTES, 'UTF-8');
}

function generatePropertyId() {
    global $propertiesDirectory;
    do {
        $id = str_pad(mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT);
    } while (file_exists("$propertiesDirectory/$id.json"));
    return $id;
}

// =============================================
// ФУНКЦИИ ДЛЯ РАБОТЫ С ЗАСТРОЙЩИКАМИ
// =============================================

/**
 * Получение списка всех юридических лиц (застройщиков)
 */
function getLegalEntitiesList() {
    global $legalEntitiesDirectory;
    $list = [];
    if (is_dir($legalEntitiesDirectory)) {
        foreach (glob("$legalEntitiesDirectory/*.json") as $file) {
            $e = json_decode(file_get_contents($file), true);
            if ($e && isset($e['id'])) {
                $list[$e['id']] = ($e['name'] ?? '') . ' (ID: ' . $e['id'] . ')';
            }
        }
    }
    return $list;
}

/**
 * Получение данных юридического лица по ID
 */
function getLegalEntityData($id) {
    global $legalEntitiesDirectory;
    $file = "$legalEntitiesDirectory/$id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

/**
 * Получение названия застройщика по ID
 */
function getDeveloperName($developer_id) {
    if (empty($developer_id)) {
        return null;
    }
    $entity = getLegalEntityData($developer_id);
    return $entity ? $entity['name'] : null;
}

/**
 * Получение объектов недвижимости, построенных конкретным застройщиком
 */
function getPropertiesByDeveloper($developer_id) {
    global $propertiesDirectory;
    $properties = [];
    if (!is_dir($propertiesDirectory)) {
        return $properties;
    }
    foreach (glob("$propertiesDirectory/*.json") as $file) {
        $p = json_decode(file_get_contents($file), true);
        if (isset($p['developer_id']) && $p['developer_id'] == $developer_id) {
            $properties[] = $p;
        }
    }
    return $properties;
}

/**
 * Получение статистики по застройщику
 */
function getDeveloperStats($developer_id) {
    $properties = getPropertiesByDeveloper($developer_id);
    $stats = [
        'total_properties' => count($properties),
        'total_value' => 0,
        'total_area' => 0,
        'by_type' => [],
        'by_district' => [],
        'properties' => $properties
    ];
    
    foreach ($properties as $p) {
        $stats['total_value'] += floatval($p['total_cost'] ?? 0);
        $stats['total_area'] += floatval($p['area'] ?? 0);
        
        $type = $p['type'] ?? 'Не указан';
        if (!isset($stats['by_type'][$type])) {
            $stats['by_type'][$type] = ['count' => 0, 'value' => 0];
        }
        $stats['by_type'][$type]['count']++;
        $stats['by_type'][$type]['value'] += floatval($p['total_cost'] ?? 0);
        
        $district = $p['district'] ?? 'Не указан';
        if (!isset($stats['by_district'][$district])) {
            $stats['by_district'][$district] = ['count' => 0, 'value' => 0];
        }
        $stats['by_district'][$district]['count']++;
        $stats['by_district'][$district]['value'] += floatval($p['total_cost'] ?? 0);
    }
    
    return $stats;
}

// =============================================
// ОСНОВНЫЕ ФУНКЦИИ ДЛЯ РАБОТЫ С НЕДВИЖИМОСТЬЮ
// =============================================

function registerProperty($type, $kind, $name, $owner_id, $owner_type, $city, $street, $house, $litera, $area, $price_per_m2, $district, $build_date, $developer_id = null) {
    global $propertiesDirectory;
    $property_id = generatePropertyId();
    $total_cost = floatval($area) * floatval($price_per_m2);
    
    // Формируем полный адрес для обратной совместимости
    $full_address = $city;
    if (!empty($street)) $full_address .= ', ул. ' . $street;
    if (!empty($house)) $full_address .= ', д. ' . $house;
    if (!empty($litera)) $full_address .= ', лит. ' . $litera;
    
    // Получаем название застройщика, если указан
    $developer_name = null;
    if (!empty($developer_id)) {
        $developer = getLegalEntityData($developer_id);
        $developer_name = $developer ? $developer['name'] : null;
    }
    
    $data = [
        'property_id' => $property_id,
        'id' => $property_id,
        'type' => $type,
        'kind' => $kind,
        'name' => $name,
        'owner_id' => $owner_id,
        'owner_type' => $owner_type,
        'address' => $full_address,
        'city' => $city,
        'street' => $street,
        'house' => $house,
        'litera' => $litera,
        'area' => $area,
        'price_per_m2' => $price_per_m2,
        'district' => $district,
        'build_date' => $build_date,
        'total_cost' => $total_cost,
        'registration_date' => date('Y-m-d H:i:s'),
        // Новые поля для застройщика
        'developer_id' => $developer_id,
        'developer_name' => $developer_name
    ];
    file_put_contents("$propertiesDirectory/$property_id.json", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    return $property_id;
}

function editProperty($id, $data) {
    global $propertiesDirectory;
    $file = "$propertiesDirectory/$id.json";
    if (!file_exists($file)) return false;

    $property = json_decode(file_get_contents($file), true);
    
    $updates = array();
    foreach ($data as $key => $value) {
        if ($value !== '' && $value !== null) {
            $updates[$key] = $value;
        }
    }

    $property = array_merge($property, $updates);

    // Если изменился developer_id, обновляем developer_name
    if (isset($updates['developer_id'])) {
        if (!empty($updates['developer_id'])) {
            $developer = getLegalEntityData($updates['developer_id']);
            $property['developer_name'] = $developer ? $developer['name'] : null;
        } else {
            $property['developer_name'] = null;
        }
    }

    // Обновляем полный адрес для обратной совместимости
    $full_address = $property['city'] ?? '';
    if (!empty($property['street'] ?? '')) $full_address .= ', ул. ' . $property['street'];
    if (!empty($property['house'] ?? '')) $full_address .= ', д. ' . $property['house'];
    if (!empty($property['litera'] ?? '')) $full_address .= ', лит. ' . $property['litera'];
    $property['address'] = $full_address;

    // пересчитываем стоимость, если изменились ключевые поля
    if (isset($updates['area']) || isset($updates['price_per_m2'])) {
        $property['total_cost'] = floatval($property['area'] ?? 0) * floatval($property['price_per_m2'] ?? 0);
    }

    file_put_contents($file, json_encode($property, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    return true;
}

function viewProperty($property_id) {
    global $propertiesDirectory;
    $file = "$propertiesDirectory/$property_id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

function listAllProperties() {
    global $propertiesDirectory;
    $properties = [];
    foreach (glob("$propertiesDirectory/*.json") as $file) {
        $properties[] = json_decode(file_get_contents($file), true);
    }
    return $properties;
}

function searchProperty($name) {
    global $propertiesDirectory;
    $properties = [];
    foreach (glob("$propertiesDirectory/*.json") as $file) {
        $p = json_decode(file_get_contents($file), true);
        if ($name === '' || stripos($p['name'] ?? '', $name) !== false) {
            $properties[] = $p;
        }
    }
    return $properties;
}

function deleteProperty($id) {
    global $propertiesDirectory;
    $file = "$propertiesDirectory/$id.json";
    if (file_exists($file)) {
        unlink($file);
        return true;
    }
    return false;
}

function getCitizensList() {
    global $directory;
    $list = [];
    if (is_dir($directory)) {
        foreach (glob("$directory/*.json") as $file) {
            $c = json_decode(file_get_contents($file), true);
            if ($c && isset($c['id'])) {
                $list[$c['id']] = ($c['name'] ?? '') . ' ' . ($c['surname'] ?? '') . ' (ID: ' . $c['id'] . ')';
            }
        }
    }
    return $list;
}

// Упрощенная функция для получения имени владельца
function getOwnerName($owner_type, $owner_id) {
    if (empty($owner_type)) {
        return null;
    }
    
    if ($owner_type === 'state') {
        return 'Совет министров Королевства Нэц';
    }
    
    if ($owner_type === 'citizen') {
        global $directory;
        $file = "$directory/$owner_id.json";
        if (file_exists($file)) {
            $c = json_decode(file_get_contents($file), true);
            return ($c['name'] ?? '') . ' ' . ($c['surname'] ?? '');
        }
    }
    
    if ($owner_type === 'legal_entity') {
        global $legalEntitiesDirectory;
        $file = "$legalEntitiesDirectory/$owner_id.json";
        if (file_exists($file)) {
            $e = json_decode(file_get_contents($file), true);
            return $e['name'] ?? '';
        }
    }
    
    return null;
}

// Функция для получения детальной информации о владельце (для карточки)
function getOwnerDetails($owner_id, $owner_type) {
    if (empty($owner_id) || empty($owner_type)) return null;

    if ($owner_type === 'state') {
        return [
            'type' => 'state',
            'name' => 'Совет министров Королевства Нэц',
            'id' => 'GOV'
        ];
    }

    global $directory, $legalEntitiesDirectory;
    if ($owner_type === 'citizen') {
        $file = "$directory/$owner_id.json";
        if (file_exists($file)) {
            $c = json_decode(file_get_contents($file), true);
            return [
                'type' => 'citizen',
                'name' => ($c['name'] ?? '') . ' ' . ($c['surname'] ?? ''),
                'id' => $owner_id,
                'data' => $c
            ];
        }
    } elseif ($owner_type === 'legal_entity') {
        $file = "$legalEntitiesDirectory/$owner_id.json";
        if (file_exists($file)) {
            $e = json_decode(file_get_contents($file), true);
            return [
                'type' => 'legal',
                'name' => $e['name'] ?? '',
                'id' => $owner_id,
                'data' => $e
            ];
        }
    }
    return null;
}

// Функция для получения названия населенного пункта
function getSettlementInfo($settlement_id) {
    global $settlementsDirectory;
    if (empty($settlement_id)) return 'Не указан';
    
    $file = "$settlementsDirectory/$settlement_id.json";
    if (file_exists($file)) {
        $s = json_decode(file_get_contents($file), true);
        return $s['name'] ?? 'Неизвестный населенный пункт';
    }
    return 'Неизвестный населенный пункт';
}

// Функция для получения названия округа
function getDistrictName($district_key) {
    global $districts;
    return $districts[$district_key] ?? 'Неизвестный округ';
}

// Получение полной статистики по объекту недвижимости
function getPropertyFullStats($property_id) {
    $property = viewProperty($property_id);
    if (!$property) {
        return null;
    }
    
    $stats = [
        'property' => $property,
        'owner_details' => getOwnerDetails($property['owner_id'] ?? '', $property['owner_type'] ?? ''),
        'settlement_name' => getSettlementInfo($property['city'] ?? ''),
        'district_name' => getDistrictName($property['district'] ?? ''),
        'price_per_sqm' => floatval($property['price_per_m2'] ?? 0),
        'total_value' => floatval($property['total_cost'] ?? 0),
        'area' => floatval($property['area'] ?? 0),
        'build_year' => !empty($property['build_date']) ? date('Y', strtotime($property['build_date'])) : 'Не указан',
        // Информация о застройщике
        'developer_name' => $property['developer_name'] ?? null,
        'developer_id' => $property['developer_id'] ?? null,
        'developer_data' => !empty($property['developer_id']) ? getLegalEntityData($property['developer_id']) : null
    ];
    
    return $stats;
}

// =============================================
// Функция формирования отчета
// =============================================
function generateReport($filter_type = '', $filter_district = '', $filter_kind = '', $filter_developer = '') {
    $properties = listAllProperties();
    $report = [
        'total_count' => count($properties),
        'total_value' => 0,
        'total_area' => 0,
        'by_type' => [],
        'by_district' => [],
        'by_kind' => [],
        'by_city' => [],
        'by_owner_type' => ['citizen' => 0, 'legal_entity' => 0, 'state' => 0, 'no_owner' => 0],
        'by_developer' => [],
        'avg_price_per_m2' => 0,
        'oldest_property' => null,
        'newest_property' => null,
        'most_expensive' => null,
        'filtered_properties' => []
    ];

    $price_sum = 0;
    $price_count = 0;

    foreach ($properties as $p) {
        // Применяем фильтры, если они заданы
        if ($filter_type && $p['type'] != $filter_type) continue;
        if ($filter_district && $p['district'] != $filter_district) continue;
        if ($filter_kind && $p['kind'] != $filter_kind) continue;
        if ($filter_developer && ($p['developer_id'] ?? '') != $filter_developer) continue;

        $report['filtered_properties'][] = $p;
        $report['total_value'] += $p['total_cost'] ?? 0;
        $report['total_area'] += $p['area'] ?? 0;

        $type = $p['type'] ?? 'Не указан';
        if (!isset($report['by_type'][$type])) {
            $report['by_type'][$type] = ['count' => 0, 'value' => 0, 'area' => 0];
        }
        $report['by_type'][$type]['count']++;
        $report['by_type'][$type]['value'] += $p['total_cost'] ?? 0;
        $report['by_type'][$type]['area'] += $p['area'] ?? 0;

        $district = $p['district'] ?? 'Не указан';
        if (!isset($report['by_district'][$district])) {
            $report['by_district'][$district] = ['count' => 0, 'value' => 0];
        }
        $report['by_district'][$district]['count']++;
        $report['by_district'][$district]['value'] += $p['total_cost'] ?? 0;

        $city = $p['city'] ?? 'Не указан';
        if (!isset($report['by_city'][$city])) {
            $report['by_city'][$city] = ['count' => 0, 'value' => 0];
        }
        $report['by_city'][$city]['count']++;
        $report['by_city'][$city]['value'] += $p['total_cost'] ?? 0;

        $kind = $p['kind'] ?? 'Не указан';
        if (!isset($report['by_kind'][$kind])) {
            $report['by_kind'][$kind] = ['count' => 0, 'value' => 0];
        }
        $report['by_kind'][$kind]['count']++;
        $report['by_kind'][$kind]['value'] += $p['total_cost'] ?? 0;

        // Статистика по застройщикам
        $developer_id = $p['developer_id'] ?? 'Не указан';
        $developer_name = $p['developer_name'] ?? 'Не указан';
        $developer_key = $developer_id . '|' . $developer_name;
        if (!isset($report['by_developer'][$developer_key])) {
            $report['by_developer'][$developer_key] = [
                'developer_id' => $developer_id,
                'developer_name' => $developer_name,
                'count' => 0,
                'value' => 0,
                'area' => 0
            ];
        }
        $report['by_developer'][$developer_key]['count']++;
        $report['by_developer'][$developer_key]['value'] += $p['total_cost'] ?? 0;
        $report['by_developer'][$developer_key]['area'] += $p['area'] ?? 0;

        if (empty($p['owner_type'])) {
            $report['by_owner_type']['no_owner']++;
        } else {
            $report['by_owner_type'][$p['owner_type']]++;
        }

        if (!empty($p['price_per_m2'])) {
            $price_sum += $p['price_per_m2'];
            $price_count++;
        }

        if (!empty($p['build_date'])) {
            if (is_null($report['oldest_property']) || $p['build_date'] < $report['oldest_property']['build_date']) {
                $report['oldest_property'] = $p;
            }
            if (is_null($report['newest_property']) || $p['build_date'] > $report['newest_property']['build_date']) {
                $report['newest_property'] = $p;
            }
        }

        if (is_null($report['most_expensive']) || ($p['total_cost'] ?? 0) > $report['most_expensive']['total_cost']) {
            $report['most_expensive'] = $p;
        }
    }

    $report['avg_price_per_m2'] = $price_count > 0 ? round($price_sum / $price_count, 2) : 0;
    
    return $report;
}

// ────────────────────────────────────────────────
// Обработка форм
// ────────────────────────────────────────────────

$action = $_GET['action'] ?? '';
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if ($action === 'register_property') {
        $type = sanitizeInput($_POST['type']);
        $kind = sanitizeInput($_POST['kind']);
        $name = trim($_POST['name'] ?? '');
        $owner_id = sanitizeInput($_POST['owner_id'] ?? '');
        $owner_type = sanitizeInput($_POST['owner_type'] ?? '');
        $city = sanitizeInput($_POST['city'] ?? '');
        $street = sanitizeInput($_POST['street'] ?? '');
        $house = sanitizeInput($_POST['house'] ?? '');
        $litera = sanitizeInput($_POST['litera'] ?? '');
        $area = floatval($_POST['area'] ?? 0);
        $price_per_m2 = floatval($_POST['price_per_m2'] ?? 0);
        $district = sanitizeInput($_POST['district']);
        $build_date = sanitizeInput($_POST['build_date']);
        $developer_id = !empty($_POST['developer_id']) ? sanitizeInput($_POST['developer_id']) : null;
        
        $property_id = registerProperty($type, $kind, $name, $owner_id, $owner_type, $city, $street, $house, $litera, $area, $price_per_m2, $district, $build_date, $developer_id);
        $message = "Объект недвижимости успешно зарегистрирован. ID: <strong>$property_id</strong>";
        $message_type = 'success';
    }
    elseif ($action === 'edit_property') {
        $id = sanitizeInput($_POST['id'] ?? '');
        $data = [
            'type'        => sanitizeInput($_POST['type'] ?? ''),
            'kind'        => sanitizeInput($_POST['kind'] ?? ''),
            'name'        => sanitizeInput($_POST['name'] ?? ''),
            'owner_id'    => sanitizeInput($_POST['owner_id'] ?? ''),
            'owner_type'  => sanitizeInput($_POST['owner_type'] ?? ''),
            'city'        => sanitizeInput($_POST['city'] ?? ''),
            'street'      => sanitizeInput($_POST['street'] ?? ''),
            'house'       => sanitizeInput($_POST['house'] ?? ''),
            'litera'      => sanitizeInput($_POST['litera'] ?? ''),
            'area'        => floatval($_POST['area'] ?? 0),
            'price_per_m2'=> floatval($_POST['price_per_m2'] ?? 0),
            'district'    => sanitizeInput($_POST['district'] ?? ''),
            'build_date'  => sanitizeInput($_POST['build_date'] ?? ''),
            'developer_id'=> !empty($_POST['developer_id']) ? sanitizeInput($_POST['developer_id']) : null
        ];
        if (editProperty($id, $data)) {
            $message = "Данные объекта ID <strong>$id</strong> успешно обновлены.";
            $message_type = 'success';
        } else {
            $message = "Объект с ID <strong>$id</strong> не найден.";
            $message_type = 'error';
        }
    }
    elseif ($action === 'delete_property') {
        $id = sanitizeInput($_POST['id'] ?? '');
        if (deleteProperty($id)) {
            $message = "Объект недвижимости ID <strong>$id</strong> удалён.";
            $message_type = 'success';
            header("Location: ?action=list_properties");
            exit;
        } else {
            $message = "Объект с ID <strong>$id</strong> не найден.";
            $message_type = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRS · Реестр недвижимости</title>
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

        /* Property Grid */
        .property-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin: 24px 0;
        }

        .property-card {
            background: white;
            border-radius: 20px;
            border: 1px solid #e9edf2;
            overflow: hidden;
            transition: all 0.2s;
        }

        .property-card:hover {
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

        .property-icon {
            width: 48px;
            height: 48px;
            background: #f0f4fa;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: #1a4d8c;
        }

        .property-main h3 {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .property-id {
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
            width: 100px;
            color: #64748b;
        }

        .info-value {
            flex: 1;
            color: #1e293b;
            font-weight: 500;
        }

        .price-tag {
            font-size: 20px;
            font-weight: 700;
            color: #1a4d8c;
            margin: 12px 0;
        }

        .type-badge {
            display: inline-block;
            padding: 4px 12px;
            background: #e9edf2;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            color: #1e293b;
        }

        .owner-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }

        .owner-badge.citizen {
            background: #e8f5e9;
            color: #1b5e20;
        }

        .owner-badge.legal_entity {
            background: #fff3e0;
            color: #e65100;
        }

        .owner-badge.state {
            background: #e3f2fd;
            color: #0d47a1;
        }

        .owner-badge.no-owner {
            background: #fee2e2;
            color: #b91c1c;
        }

        .developer-badge {
            display: inline-block;
            padding: 4px 12px;
            background: #ede9fe;
            color: #5b21b6;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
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

        /* Property View Styles */
        .property-view-container {
            background: white;
            border-radius: 24px;
            border: 1px solid #e9edf2;
            overflow: hidden;
            margin: 24px 0;
        }

        .property-view-header {
            background: linear-gradient(135deg, #1a4d8c, #0f3a6b);
            color: white;
            padding: 32px;
            display: flex;
            align-items: center;
            gap: 24px;
            flex-wrap: wrap;
        }

        .property-view-icon {
            width: 80px;
            height: 80px;
            background: rgba(255,255,255,0.2);
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
        }

        .property-view-title h1 {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .property-view-title p {
            font-size: 16px;
            opacity: 0.9;
        }

        .property-view-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            padding: 24px;
            background: #f8fafc;
            border-bottom: 1px solid #e9edf2;
        }

        .property-stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e9edf2;
        }

        .property-stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1a4d8c;
            margin-bottom: 4px;
        }

        .property-stat-label {
            font-size: 14px;
            color: #64748b;
        }

        .property-stat-sub {
            font-size: 13px;
            color: #10b981;
            margin-top: 8px;
        }

        .property-view-section {
            padding: 32px;
            border-bottom: 1px solid #e9edf2;
        }

        .property-view-section:last-child {
            border-bottom: none;
        }

        .property-view-section h2 {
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

        /* Badges */
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-primary {
            background: #dbeafe;
            color: #1e40af;
        }

        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-warning {
            background: #fed7aa;
            color: #92400e;
        }

        .badge-info {
            background: #e0f2fe;
            color: #0369a1;
        }

        /* Address display */
        .address-display {
            background: #f8fafc;
            border-radius: 12px;
            padding: 16px;
            margin-top: 8px;
            font-size: 15px;
            border-left: 3px solid #1a4d8c;
        }

        /* Developer section */
        .developer-section {
            background: #ede9fe;
            border-radius: 12px;
            padding: 16px;
            margin-top: 8px;
            border-left: 3px solid #7c3aed;
        }

        .developer-section .info-item-label {
            color: #5b21b6;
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

        /* Litera field toggle */
        .litera-field {
            transition: all 0.3s ease;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            .form-group.full-width {
                grid-column: span 1;
            }
            .property-grid {
                grid-template-columns: 1fr;
            }
            .hero {
                padding: 24px;
            }
            .stats-grid {
                width: 100%;
                justify-content: space-around;
            }
            .property-view-header {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container header-content">
            <div class="logo-area">
                <div class="logo-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></div>
                <div class="logo-text">Properties <span>· Реестр недвижимости</span></div>
            </div>
            <div class="nav-links">
                <a href="?action=list_properties" class="nav-link <?php echo $action === 'list_properties' ? 'active' : ''; ?>">Список</a>
                <a href="?action=register_property" class="nav-link <?php echo $action === 'register_property' ? 'active' : ''; ?>">Регистрация</a>
                <a href="?action=search_property" class="nav-link <?php echo $action === 'search_property' ? 'active' : ''; ?>">Поиск</a>
                <a href="?action=report" class="nav-link <?php echo $action === 'report' ? 'active' : ''; ?>">Отчеты</a>
                <a href="index.php" class="nav-link back-home">← На главную CRS</a>
            </div>
        </div>
    </div>

    <div class="container">
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?>"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $message_type === "error" ? '<path d="M18 6 6 18"/><path d="M6 6l12 12"/>' : '<path d="M20 6 9 17l-5-5"/>'; ?></svg><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if ($action === 'list_properties' || (!$action && !isset($_GET['property_id']))): 
            $properties = listAllProperties();
            $legalEntities = getLegalEntitiesList();
        ?>
            <!-- Hero Section -->
            <div class="hero">
                <div class="hero-content">
                    <h1>Реестр недвижимости</h1>
                    <p>Управление объектами недвижимости всех форм собственности</p>
                </div>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo count($properties); ?></div>
                        <div class="stat-label">Всего объектов</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number">
                            <?php 
                            $total_value = 0;
                            foreach ($properties as $p) {
                                $total_value += $p['total_cost'] ?? 0;
                            }
                            echo number_format($total_value / 1000000, 1) . 'M';
                            ?>
                        </div>
                        <div class="stat-label">Общая стоимость</div>
                    </div>
                </div>
            </div>

            <div class="section-header">
                <h2 class="section-title">Зарегистрированные объекты недвижимости</h2>
                <a href="?action=register_property" class="btn btn-primary"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Регистрация нового</a>
            </div>

            <?php if (empty($properties)): ?>
                <div style="text-align: center; padding: 60px; background: white; border-radius: 24px; border: 1px solid #e9edf2;">
                    <div style="margin-bottom: 16px; color: #94a3b8;"><svg class="ico" style="width: 48px; height: 48px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></div>
                    <h3 style="margin-bottom: 8px;">Нет зарегистрированных объектов</h3>
                    <p style="color: #64748b; margin-bottom: 24px;">Начните с регистрации первого объекта недвижимости</p>
                    <a href="?action=register_property" class="btn btn-primary">Зарегистрировать</a>
                </div>
            <?php else: ?>
                <div class="property-grid">
                    <?php foreach ($properties as $p): ?>
                        <div class="property-card">
                            <div class="card-header">
                                <div class="property-icon">
                                    <?php
                                    $icons = [
                                        'Уаңджат маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>',
                                        'Сұкромны маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/><path d="M17 9V5h3v4"/></svg>',
                                        'Лагбөнат маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M4 21V10l5 3.5V10l5 3.5V10l5 3.5V21"/><path d="M4 10V4h3v6"/></svg>',
                                        'Маеток БалФ:ё' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg>',
                                        'Чұжденски маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18z"/></svg>'
                                    ];
                                    echo $icons[$p['type']] ?? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg>';
                                    ?>
                                </div>
                                <div class="property-main">
                                    <h3><?php echo htmlspecialchars($p['name'] ?? 'Без названия'); ?></h3>
                                    <span class="property-id">ID: <?php echo $p['id']; ?></span>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="info-row">
                                    <span class="info-label">Тип</span>
                                    <span class="info-value">
                                        <span class="type-badge"><?php echo htmlspecialchars($p['type'] ?? '—'); ?></span>
                                    </span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Владелец</span>
                                    <span class="info-value">
                                        <?php
                                        if (!empty($p['owner_type'])) {
                                            $owner_name = getOwnerName($p['owner_type'], $p['owner_id'] ?? '');
                                            if ($owner_name) {
                                                $badge_class = '';
                                                $icon = '';
                                                if ($p['owner_type'] === 'state') {
                                                    $badge_class = 'state';
                                                    $icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> ';
                                                } elseif ($p['owner_type'] === 'citizen') {
                                                    $badge_class = 'citizen';
                                                    $icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> ';
                                                } elseif ($p['owner_type'] === 'legal_entity') {
                                                    $badge_class = 'legal_entity';
                                                    $icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg> ';
                                                }
                                                echo '<span class="owner-badge ' . $badge_class . '">' . $icon . htmlspecialchars($owner_name) . '</span>';
                                            } else {
                                                echo '<span class="owner-badge no-owner"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Владелец не найден</span>';
                                            }
                                        } else {
                                            echo '<span class="owner-badge no-owner"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Нет владельца</span>';
                                        }
                                        ?>
                                    </span>
                                </div>
                                <?php if (!empty($p['developer_name'])): ?>
                                <div class="info-row">
                                    <span class="info-label">Застройщик</span>
                                    <span class="info-value">
                                        <span class="developer-badge"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M6 21V5a1 1 0 0 1 1-1h2v17"/><path d="M9 8h11l2 4h-9"/><path d="M18 12v3"/><path d="M16.5 17h3l-1.5 4z"/></svg> <?php echo htmlspecialchars($p['developer_name']); ?></span>
                                    </span>
                                </div>
                                <?php endif; ?>
                                <div class="price-tag">
                                    <?php echo number_format($p['total_cost'] ?? 0, 0, '', ' '); ?> чякө
                                </div>
                                <div class="info-row">
                                    <span class="info-label"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> Адрес</span>
                                    <span class="info-value">
                                        <?php 
                                        $address_parts = [];
                                        if (!empty($p['city'])) $address_parts[] = getSettlementInfo($p['city']);
                                        if (!empty($p['street'])) $address_parts[] = 'ул. ' . $p['street'];
                                        if (!empty($p['house'])) $address_parts[] = 'д. ' . $p['house'];
                                        if (!empty($p['litera'])) $address_parts[] = 'лит. ' . $p['litera'];
                                        echo htmlspecialchars(implode(', ', $address_parts) ?: 'Адрес не указан');
                                        ?>
                                    </span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 4-6 2v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14"/><path d="M15 6v14"/></svg> Округ</span>
                                    <span class="info-value"><?php echo getDistrictName($p['district'] ?? ''); ?></span>
                                </div>
                            </div>
                            <div class="card-footer">
                                <div class="action-buttons">
                                    <a href="?action=view_property&property_id=<?php echo $p['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg></a>
                                    <a href="?action=edit_property&property_id=<?php echo $p['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a>
                                    <button onclick="showDeleteModal('<?php echo $p['id']; ?>', '<?php echo htmlspecialchars($p['name'] ?? 'Без названия'); ?>')" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($action === 'view_property' && isset($_GET['property_id'])): 
            $stats = getPropertyFullStats(sanitizeInput($_GET['property_id']));
            $property = $stats ? $stats['property'] : null;
            if ($property): 
        ?>
            <div class="back-button">
                <a href="?action=list_properties" class="btn btn-outline">← Назад к списку</a>
            </div>

            <div class="property-view-container">
                <!-- Header -->
                <div class="property-view-header">
                    <div class="property-view-icon">
                        <?php
                        $icons = [
                            'Уаңджат маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>',
                            'Сұкромны маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/><path d="M17 9V5h3v4"/></svg>',
                            'Лагбөнат маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M4 21V10l5 3.5V10l5 3.5V10l5 3.5V21"/><path d="M4 10V4h3v6"/></svg>',
                            'Маеток БалФ:ё' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg>',
                            'Чұжденски маеток' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18z"/></svg>'
                        ];
                        echo $icons[$property['type']] ?? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg>';
                        ?>
                    </div>
                    <div class="property-view-title">
                        <h1><?php echo htmlspecialchars($property['name'] ?? 'Без названия'); ?></h1>
                        <p>ID: <?php echo $property['id']; ?> · Зарегистрировано: <?php echo isset($property['registration_date']) ? date('d.m.Y', strtotime($property['registration_date'])) : 'Не указано'; ?></p>
                    </div>
                </div>

                <!-- Stats -->
                <div class="property-view-stats">
                    <div class="property-stat-card">
                        <div class="property-stat-value"><?php echo number_format($stats['total_value'], 0, '', ' '); ?> чякө</div>
                        <div class="property-stat-label">Общая стоимость</div>
                        <div class="property-stat-sub"><?php echo number_format($stats['price_per_sqm'], 2, ',', ' '); ?> чякө/м²</div>
                    </div>
                    <div class="property-stat-card">
                        <div class="property-stat-value"><?php echo number_format($stats['area'], 2, ',', ' '); ?> м²</div>
                        <div class="property-stat-label">Площадь</div>
                    </div>
                    <div class="property-stat-card">
                        <div class="property-stat-value"><?php echo $stats['build_year']; ?></div>
                        <div class="property-stat-label">Год постройки</div>
                    </div>
                </div>

                <!-- Основная информация -->
                <div class="property-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9z"/><path d="M15 4.5h2a2 2 0 0 1 2 2V20a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2h2"/><path d="M9 11.5h6"/><path d="M9 15.5h6"/></svg> Основная информация</h2>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-item-label">Наименование</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($property['name'] ?? '—'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Тип собственности</span>
                            <span class="info-item-value">
                                <span class="badge badge-primary"><?php echo htmlspecialchars($property['type'] ?? '—'); ?></span>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Вид недвижимости</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($property['kind'] ?? '—'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Дата постройки</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($property['build_date'] ?? '—'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Округ</span>
                            <span class="info-item-value"><?php echo $stats['district_name']; ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Дата регистрации</span>
                            <span class="info-item-value"><?php echo isset($property['registration_date']) ? date('d.m.Y H:i', strtotime($property['registration_date'])) : '—'; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Адрес -->
                <div class="property-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> Адрес</h2>
                    <div class="address-display">
                        <?php 
                        $address_parts = [];
                        if (!empty($property['city'])) $address_parts[] = '<strong>Населенный пункт:</strong> ' . getSettlementInfo($property['city']);
                        if (!empty($property['street'])) $address_parts[] = '<strong>Улица:</strong> ' . $property['street'];
                        if (!empty($property['house'])) $address_parts[] = '<strong>Дом:</strong> ' . $property['house'];
                        if (!empty($property['litera'])) $address_parts[] = '<strong>Литера:</strong> ' . $property['litera'];
                        echo implode('<br>', $address_parts) ?: 'Адрес не указан';
                        ?>
                    </div>
                </div>

                <!-- Владелец -->
                <div class="property-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Владелец</h2>
                    <?php if ($stats['owner_details']): ?>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-item-label">Тип владельца</span>
                            <span class="info-item-value">
                                <span class="owner-badge <?php echo $stats['owner_details']['type']; ?>">
                                    <?php if ($stats['owner_details']['type'] === 'state'): ?><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Государство
                                    <?php elseif ($stats['owner_details']['type'] === 'citizen'): ?><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Гражданин
                                    <?php else: ?><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg> Юридическое лицо
                                    <?php endif; ?>
                                </span>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Наименование</span>
                            <span class="info-item-value">
                                <?php echo htmlspecialchars($stats['owner_details']['name']); ?>
                                <br><small style="color: #64748b;">ID: <?php echo $stats['owner_details']['id']; ?></small>
                            </span>
                        </div>
                        <?php if ($stats['owner_details']['type'] === 'citizen' && isset($stats['owner_details']['data'])): ?>
                        <div class="info-item">
                            <span class="info-item-label">Место жительства</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($stats['owner_details']['data']['residence'] ?? 'Не указано'); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($stats['owner_details']['type'] === 'legal' && isset($stats['owner_details']['data'])): ?>
                        <div class="info-item">
                            <span class="info-item-label">Адрес юрлица</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($stats['owner_details']['data']['address'] ?? 'Не указан'); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div style="margin-top: 16px;">
                        <?php if ($stats['owner_details']['type'] === 'citizen'): ?>
                            <a href="index.php?action=view_citizen&citizen_id=<?php echo $stats['owner_details']['id']; ?>" class="btn btn-outline btn-sm" target="_blank">Перейти к гражданину →</a>
                        <?php elseif ($stats['owner_details']['type'] === 'legal'): ?>
                            <a href="legal_entities.php?action=view&id=<?php echo $stats['owner_details']['id']; ?>" class="btn btn-outline btn-sm" target="_blank">Перейти к юрлицу →</a>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                        <p class="text-muted">Владелец не зарегистрирован в системе</p>
                    <?php endif; ?>
                </div>

                <!-- Застройщик -->
                <div class="property-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M6 21V5a1 1 0 0 1 1-1h2v17"/><path d="M9 8h11l2 4h-9"/><path d="M18 12v3"/><path d="M16.5 17h3l-1.5 4z"/></svg> Застройщик</h2>
                    <?php if (!empty($stats['developer_name']) && !empty($stats['developer_id'])): ?>
                        <div class="developer-section">
                            <div class="info-grid">
                                <div class="info-item">
                                    <span class="info-item-label">Наименование застройщика</span>
                                    <span class="info-item-value"><?php echo htmlspecialchars($stats['developer_name']); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-item-label">ID застройщика</span>
                                    <span class="info-item-value"><?php echo htmlspecialchars($stats['developer_id']); ?></span>
                                </div>
                                <?php if ($stats['developer_data']): ?>
                                <div class="info-item">
                                    <span class="info-item-label">Тип организации</span>
                                    <span class="info-item-value"><?php echo htmlspecialchars($stats['developer_data']['type'] ?? 'Не указан'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span class="info-item-label">Адрес</span>
                                    <span class="info-item-value"><?php echo htmlspecialchars($stats['developer_data']['address'] ?? 'Не указан'); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div style="margin-top: 12px;">
                                <a href="legal_entities.php?action=view&id=<?php echo $stats['developer_id']; ?>" class="btn btn-outline btn-sm" target="_blank">Перейти к застройщику →</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">Застройщик не указан</p>
                    <?php endif; ?>
                </div>

                <!-- Характеристики -->
                <div class="property-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><rect x="7" y="11" width="3" height="7"/><rect x="12" y="7" width="3" height="11"/><rect x="17" y="14" width="3" height="4"/></svg> Характеристики</h2>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-item-label">Площадь</span>
                            <span class="info-item-value"><?php echo number_format($property['area'] ?? 0, 2, ',', ' '); ?> м²</span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Цена за м²</span>
                            <span class="info-item-value"><?php echo number_format($property['price_per_m2'] ?? 0, 2, ',', ' '); ?> чякө</span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Общая стоимость</span>
                            <span class="info-item-value" style="font-size: 20px; font-weight: 700; color: #1a4d8c;">
                                <?php echo number_format($property['total_cost'] ?? 0, 0, '', ' '); ?> чякө
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Действия -->
                <div class="property-view-section" style="background: #f8fafc;">
                    <div style="display: flex; gap: 12px; justify-content: flex-end;">
                        <a href="?action=edit_property&property_id=<?php echo $property['id']; ?>" class="btn btn-primary"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактировать</a>
                        <button onclick="showDeleteModal('<?php echo $property['id']; ?>', '<?php echo htmlspecialchars($property['name'] ?? 'Без названия'); ?>')" class="btn btn-outline"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg> Удалить</button>
                    </div>
                </div>
            </div>
            <?php else: ?>
                <div class="alert alert-error">Объект недвижимости не найден</div>
            <?php endif; ?>

        <?php elseif (in_array($action, ['register_property', 'edit_property'])): 
            $isEdit = $action === 'edit_property';
            $property = $isEdit ? viewProperty($_GET['property_id'] ?? '') : [];
            $title = $isEdit ? 'Редактирование объекта' : 'Регистрация нового объекта';
            $settlements = [];
            if (is_dir($settlementsDirectory)) {
                foreach (glob("$settlementsDirectory/*.json") as $file) {
                    $s = json_decode(file_get_contents($file), true);
                    if ($s && isset($s['id'])) {
                        $settlements[$s['id']] = $s['name'];
                    }
                }
                asort($settlements);
            }
            $legalEntities = getLegalEntitiesList();
        ?>
            <div class="form-container">
                <div class="form-title"><?php echo $title; ?></div>
                <form action="?action=<?php echo $action; ?>" method="post" class="form-grid">
                    <input type="hidden" name="id" value="<?php echo htmlspecialchars($property['id'] ?? ''); ?>">

                    <div class="form-group full-width">
                        <label class="form-label">Наименование объекта</label>
                        <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($property['name'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Тип собственности</label>
                        <select name="type" class="form-control" required>
                            <option value="" disabled <?php if(!$isEdit) echo 'selected'; ?>>Выберите тип</option>
                            <option value="Уаңджат маеток" <?php if(($property['type']??'')==='Уаңджат маеток') echo 'selected'; ?>>Уаңджат маеток</option>
                            <option value="Сұкромны маеток" <?php if(($property['type']??'')==='Сұкромны маеток') echo 'selected'; ?>>Сұкромны маеток</option>
                            <option value="Лагбөнат маеток" <?php if(($property['type']??'')==='Лагбөнат маеток') echo 'selected'; ?>>Лагбөнат маеток</option>
                            <option value="Маеток БалФ:ё" <?php if(($property['type']??'')==='Маеток БалФ:ё') echo 'selected'; ?>>Маеток БалФ:ё</option>
                            <option value="Чұжденски маеток" <?php if(($property['type']??'')==='Чұжденски маеток') echo 'selected'; ?>>Чұжденски маеток</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Вид недвижимости</label>
                        <select name="kind" class="form-control" required>
                            <option value="" disabled <?php if(!$isEdit) echo 'selected'; ?>>Выберите вид</option>
                            <option value="Гөфәмат хәкұор" <?php if(($property['kind']??'')==='Гөфәмат хәкұор') echo 'selected'; ?>>Гөфәмат хәкұор</option>
                            <option value="Жоңмә әр уәрңзұтат тарих" <?php if(($property['kind']??'')==='Жоңмә әр уәрңзұтат тарих') echo 'selected'; ?>>Жоңмә әр уәрңзұтат тарих</option>
                            <option value="Хәкұор хылбиныләв әр вұздьат объектмә" <?php if(($property['kind']??'')==='Хәкұор хылбиныләв әр вұздьат объектмә') echo 'selected'; ?>>Хәкұор хылбиныләв әр вұздьат объектмә</option>
                            <option value="Обытны әғар" <?php if(($property['kind']??'')==='Обытны әғар') echo 'selected'; ?>>Обытны әғар</option>
                            <option value="Комерчат әғар" <?php if(($property['kind']??'')==='Комерчат әғар') echo 'selected'; ?>>Комерчат әғар</option>
                            <option value="Онрикиват әғар" <?php if(($property['kind']??'')==='Онрикиват әғар') echo 'selected'; ?>>Онрикиват әғар</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Тип владельца</label>
                        <select name="owner_type" class="form-control" id="ownerType" onchange="toggleOwnerFields()">
                            <option value="">Нет владельца</option>
                            <option value="state" <?php if(($property['owner_type']??'')==='state') echo 'selected'; ?>>Государство</option>
                            <option value="citizen" <?php if(($property['owner_type']??'')==='citizen') echo 'selected'; ?>>Гражданин</option>
                            <option value="legal_entity" <?php if(($property['owner_type']??'')==='legal_entity') echo 'selected'; ?>>Юридическое лицо</option>
                        </select>
                    </div>

                    <!-- Секция для государства (автоматически заполняется) -->
                    <div id="stateField" class="form-group full-width" style="display: <?php echo ($property['owner_type']??'') === 'state' ? 'block' : 'none'; ?>;">
                        <div class="owner-info" style="background: #f8fafc; border-radius: 12px; padding: 16px; border-left: 3px solid #0d47a1;">
                            <h4 style="margin-bottom: 8px; color: #0d47a1;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Владелец: Государство</h4>
                            <p style="color: #1e293b; font-size: 15px;"><strong>Совет министров Королевства Нэц</strong></p>
                            <input type="hidden" name="owner_id" value="GOV">
                        </div>
                    </div>

                    <div class="form-group" id="citizenField" style="display: <?php echo ($property['owner_type']??'') === 'citizen' ? 'block' : 'none'; ?>;">
                        <label class="form-label">Выберите гражданина</label>
                        <select name="owner_id" class="form-control">
                            <option value="">-- Выберите гражданина --</option>
                            <?php foreach (getCitizensList() as $id => $name): ?>
                                <option value="<?php echo $id; ?>" <?php if(($property['owner_id']??'')==$id && ($property['owner_type']??'')==='citizen') echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" id="legalField" style="display: <?php echo ($property['owner_type']??'') === 'legal_entity' ? 'block' : 'none'; ?>;">
                        <label class="form-label">Выберите юридическое лицо</label>
                        <select name="owner_id" class="form-control">
                            <option value="">-- Выберите юрлицо --</option>
                            <?php foreach (getLegalEntitiesList() as $id => $name): ?>
                                <option value="<?php echo $id; ?>" <?php if(($property['owner_id']??'')==$id && ($property['owner_type']??'')==='legal_entity') echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Населенный пункт</label>
                        <select name="city" class="form-control" required>
                            <option value="" disabled <?php if(empty($property['city'])) echo 'selected'; ?>>Выберите населенный пункт</option>
                            <?php foreach ($settlements as $id => $name): ?>
                                <option value="<?php echo $id; ?>" <?php if(($property['city']??'') == $id) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Улица</label>
                        <input type="text" name="street" class="form-control" value="<?php echo htmlspecialchars($property['street'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Дом</label>
                        <input type="text" name="house" class="form-control" value="<?php echo htmlspecialchars($property['house'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <div style="display: flex; gap: 8px; align-items: center;">
                            <div class="litera-field" id="literaField" style="flex: 1; display: <?php echo !empty($property['litera']) ? 'block' : 'none'; ?>;">
                                <input type="text" name="litera" class="form-control" placeholder="Литера" value="<?php echo htmlspecialchars($property['litera'] ?? ''); ?>">
                            </div>
                            <button type="button" class="btn btn-outline" onclick="toggleLitera()" style="height: 46px;">
                                <?php echo !empty($property['litera']) ? '− Убрать литеру' : '+ Добавить литеру'; ?>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Площадь (м²)</label>
                        <input type="number" name="area" class="form-control" step="0.01" min="0.01" value="<?php echo htmlspecialchars($property['area'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Цена за м² (чякө)</label>
                        <input type="number" name="price_per_m2" class="form-control" step="0.01" min="0" value="<?php echo htmlspecialchars($property['price_per_m2'] ?? ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Округ</label>
                        <select name="district" class="form-control" required>
                            <option value="" disabled <?php if(empty($property['district'])) echo 'selected'; ?>>Выберите округ</option>
                            <?php foreach ($districts as $key => $name): ?>
                                <option value="<?php echo $key; ?>" <?php if(($property['district']??'') == $key) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Дата постройки</label>
                        <input type="date" name="build_date" class="form-control" value="<?php echo htmlspecialchars($property['build_date'] ?? ''); ?>" required>
                    </div>

                    <!-- Поле для выбора застройщика -->
                    <div class="form-group full-width">
                        <label class="form-label"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M6 21V5a1 1 0 0 1 1-1h2v17"/><path d="M9 8h11l2 4h-9"/><path d="M18 12v3"/><path d="M16.5 17h3l-1.5 4z"/></svg> Застройщик</label>
                        <select name="developer_id" class="form-control">
                            <option value="">-- Не указан --</option>
                            <?php foreach ($legalEntities as $id => $name): ?>
                                <option value="<?php echo $id; ?>" <?php if(($property['developer_id']??'') == $id) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color: #64748b; font-size: 12px;">Укажите юридическое лицо, которое является застройщиком данного объекта</small>
                    </div>

                    <div class="form-group full-width">
                        <button type="submit" class="btn-submit">
                            <?php echo $isEdit ? 'Сохранить изменения' : 'Зарегистрировать объект'; ?>
                        </button>
                    </div>
                </form>
            </div>

        <?php elseif ($action === 'search_property'): ?>
            <div class="form-container">
                <div class="form-title">Поиск объектов недвижимости</div>
                <form method="get">
                    <input type="hidden" name="action" value="search_property">
                    <div class="form-group">
                        <label class="form-label">Поиск по названию</label>
                        <input type="text" name="name" class="form-control" value="<?php echo isset($_GET['name']) ? htmlspecialchars($_GET['name']) : ''; ?>" placeholder="Введите название объекта...">
                    </div>
                    <button type="submit" class="btn-submit">Найти</button>
                </form>
            </div>

            <?php if (isset($_GET['name']) && !empty($_GET['name'])): ?>
                <?php $results = searchProperty($_GET['name']); ?>
                <div style="margin-top: 24px;">
                    <h3 style="margin-bottom: 16px;">Результаты поиска (<?php echo count($results); ?>)</h3>
                    <?php if (empty($results)): ?>
                        <div class="alert alert-error">Ничего не найдено</div>
                    <?php else: ?>
                        <div class="property-grid">
                            <?php foreach ($results as $p): ?>
                                <div class="property-card">
                                    <div class="card-header">
                                        <div class="property-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></div>
                                        <div class="property-main">
                                            <h3><?php echo htmlspecialchars($p['name'] ?? 'Без названия'); ?></h3>
                                            <span class="property-id">ID: <?php echo $p['id']; ?></span>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="info-row">
                                            <span class="info-label">Тип</span>
                                            <span class="info-value"><?php echo htmlspecialchars($p['type'] ?? '—'); ?></span>
                                        </div>
                                        <div class="price-tag">
                                            <?php echo number_format($p['total_cost'] ?? 0, 0, '', ' '); ?> чякө
                                        </div>
                                        <?php if (!empty($p['developer_name'])): ?>
                                        <div class="info-row">
                                            <span class="info-label">Застройщик</span>
                                            <span class="info-value">
                                                <span class="developer-badge"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M6 21V5a1 1 0 0 1 1-1h2v17"/><path d="M9 8h11l2 4h-9"/><path d="M18 12v3"/><path d="M16.5 17h3l-1.5 4z"/></svg> <?php echo htmlspecialchars($p['developer_name']); ?></span>
                                            </span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-footer">
                                        <a href="?action=view_property&property_id=<?php echo $p['id']; ?>" class="btn btn-outline btn-sm">Просмотр</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($action === 'report'): 
            $filter_type = $_GET['filter_type'] ?? '';
            $filter_district = $_GET['filter_district'] ?? '';
            $filter_kind = $_GET['filter_kind'] ?? '';
            $filter_developer = $_GET['filter_developer'] ?? '';
            $report = generateReport($filter_type, $filter_district, $filter_kind, $filter_developer);
            $legalEntities = getLegalEntitiesList();
        ?>
            <div class="form-container">
                <div class="form-title">Отчет по недвижимости</div>
                <form method="get" class="form-grid">
                    <input type="hidden" name="action" value="report">
                    
                    <div class="form-group">
                        <label class="form-label">Тип собственности</label>
                        <select name="filter_type" class="form-control">
                            <option value="">Все типы</option>
                            <option value="Уаңджат маеток" <?php if($filter_type == 'Уаңджат маеток') echo 'selected'; ?>>Уаңджат маеток</option>
                            <option value="Сұкромны маеток" <?php if($filter_type == 'Сұкромны маеток') echo 'selected'; ?>>Сұкромны маеток</option>
                            <option value="Лагбөнат маеток" <?php if($filter_type == 'Лагбөнат маеток') echo 'selected'; ?>>Лагбөнат маеток</option>
                            <option value="Маеток БалФ:ё" <?php if($filter_type == 'Маеток БалФ:ё') echo 'selected'; ?>>Маеток БалФ:ё</option>
                            <option value="Чұжденски маеток" <?php if($filter_type == 'Чұжденски маеток') echo 'selected'; ?>>Чұжденски маеток</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Округ</label>
                        <select name="filter_district" class="form-control">
                            <option value="">Все округа</option>
                            <?php foreach ($districts as $key => $name): ?>
                                <option value="<?php echo $key; ?>" <?php if($filter_district == $key) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Вид недвижимости</label>
                        <select name="filter_kind" class="form-control">
                            <option value="">Все виды</option>
                            <option value="Гөфәмат хәкұор" <?php if($filter_kind == 'Гөфәмат хәкұор') echo 'selected'; ?>>Гөфәмат хәкұор</option>
                            <option value="Жоңмә әр уәрңзұтат тарих" <?php if($filter_kind == 'Жоңмә әр уәрңзұтат тарих') echo 'selected'; ?>>Жоңмә әр уәрңзұтат тарих</option>
                            <option value="Хәкұор хылбиныләв әр вұздьат объектмә" <?php if($filter_kind == 'Хәкұор хылбиныләв әр вұздьат объектмә') echo 'selected'; ?>>Хәкұор хылбиныләв әр вұздьат объектмә</option>
                            <option value="Обытны әғар" <?php if($filter_kind == 'Обытны әғар') echo 'selected'; ?>>Обытны әғар</option>
                            <option value="Комерчат әғар" <?php if($filter_kind == 'Комерчат әғар') echo 'selected'; ?>>Комерчат әғар</option>
                            <option value="Онрикиват әғар" <?php if($filter_kind == 'Онрикиват әғар') echo 'selected'; ?>>Онрикиват әғар</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Застройщик</label>
                        <select name="filter_developer" class="form-control">
                            <option value="">Все застройщики</option>
                            <?php foreach ($legalEntities as $id => $name): ?>
                                <option value="<?php echo $id; ?>" <?php if($filter_developer == $id) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group full-width">
                        <button type="submit" class="btn-submit">Применить фильтры</button>
                        <a href="?action=report" class="btn btn-outline" style="margin-left: 12px;">Сбросить</a>
                    </div>
                </form>
            </div>

            <div class="property-view-stats" style="margin-top: 24px;">
                <div class="property-stat-card">
                    <div class="property-stat-value"><?php echo count($report['filtered_properties']); ?></div>
                    <div class="property-stat-label">Объектов в отчете</div>
                    <?php if ($filter_type || $filter_district || $filter_kind || $filter_developer): ?>
                        <div class="property-stat-sub">из <?php echo $report['total_count']; ?> в реестре</div>
                    <?php endif; ?>
                </div>
                <div class="property-stat-card">
                    <div class="property-stat-value"><?php echo number_format($report['total_value'], 0, '', ' '); ?> чякө</div>
                    <div class="property-stat-label">Общая стоимость</div>
                </div>
                <div class="property-stat-card">
                    <div class="property-stat-value"><?php echo number_format($report['total_area'], 0, '', ' '); ?> м²</div>
                    <div class="property-stat-label">Общая площадь</div>
                </div>
                <div class="property-stat-card">
                    <div class="property-stat-value"><?php echo number_format($report['avg_price_per_m2'], 2, ',', ' '); ?> чякө</div>
                    <div class="property-stat-label">Средняя цена за м²</div>
                </div>
            </div>

            <?php if (!empty($report['by_developer'])): ?>
                <div class="property-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M6 21V5a1 1 0 0 1 1-1h2v17"/><path d="M9 8h11l2 4h-9"/><path d="M18 12v3"/><path d="M16.5 17h3l-1.5 4z"/></svg> Статистика по застройщикам</h2>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px;">
                        <?php foreach ($report['by_developer'] as $dev): ?>
                            <?php if ($dev['developer_id'] === 'Не указан') continue; ?>
                            <div class="property-stat-card">
                                <div style="font-weight: 700; color: #1e293b; margin-bottom: 8px;">
                                    <?php echo htmlspecialchars($dev['developer_name']); ?>
                                </div>
                                <div style="display: flex; justify-content: space-between; font-size: 14px; color: #64748b;">
                                    <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 8-9-5-9 5v8l9 5 9-5z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/></svg> <?php echo $dev['count']; ?> объектов</span>
                                    <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20 20 3l1 17z" transform="translate(-0.5 0.5) scale(0.95)"/><path d="M8 20v-3"/><path d="M12 20v-3"/><path d="M16 20v-3"/></svg> <?php echo number_format($dev['area'], 0, '', ' '); ?> м²</span>
                                </div>
                                <div style="margin-top: 4px; font-weight: 600; color: #1a4d8c;">
                                    <?php echo number_format($dev['value'], 0, '', ' '); ?> чякө
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($report['filtered_properties'])): ?>
                <div class="property-view-section">
                    <h2>Объекты в отчете</h2>
                    <div class="property-grid">
                        <?php foreach ($report['filtered_properties'] as $p): ?>
                            <div class="property-card">
                                <div class="card-header">
                                    <div class="property-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></div>
                                    <div class="property-main">
                                        <h3><?php echo htmlspecialchars($p['name'] ?? 'Без названия'); ?></h3>
                                        <span class="property-id">ID: <?php echo $p['id']; ?></span>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="info-row">
                                        <span class="info-label">Тип</span>
                                        <span class="info-value"><?php echo htmlspecialchars($p['type'] ?? '—'); ?></span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-label">Округ</span>
                                        <span class="info-value"><?php echo getDistrictName($p['district'] ?? ''); ?></span>
                                    </div>
                                    <?php if (!empty($p['developer_name'])): ?>
                                    <div class="info-row">
                                        <span class="info-label">Застройщик</span>
                                        <span class="info-value">
                                            <span class="developer-badge"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M6 21V5a1 1 0 0 1 1-1h2v17"/><path d="M9 8h11l2 4h-9"/><path d="M18 12v3"/><path d="M16.5 17h3l-1.5 4z"/></svg> <?php echo htmlspecialchars($p['developer_name']); ?></span>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    <div class="price-tag">
                                        <?php echo number_format($p['total_cost'] ?? 0, 0, '', ' '); ?> чякө
                                    </div>
                                </div>
                                <div class="card-footer">
                                    <a href="?action=view_property&property_id=<?php echo $p['id']; ?>" class="btn btn-outline btn-sm">Просмотр</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="hero">
                <div class="hero-content">
                    <h1>Реестр недвижимости</h1>
                    <p>Выберите действие для работы с объектами недвижимости</p>
                </div>
            </div>
        <?php endif; ?>

        <div class="footer">
            <p>© 2025 Citizen Registration System · Модуль управления недвижимостью</p>
            <p style="margin-top: 8px; font-size: 12px;">Все данные хранятся в папке "properties"</p>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <h3 class="modal-title">Подтверждение удаления</h3>
            <p>Вы уверены, что хотите удалить объект недвижимости <span id="deletePropertyName"></span>?</p>
            <p style="color: #dc2626; font-size: 14px; margin-top: 8px;">Это действие нельзя отменить.</p>
            <form method="post" id="deleteForm">
                <input type="hidden" name="action" value="delete_property">
                <input type="hidden" name="id" id="deletePropertyId">
                <div class="modal-actions">
                    <button type="button" onclick="hideDeleteModal()" class="btn btn-outline" style="flex: 1;">Отмена</button>
                    <button type="submit" class="btn btn-primary" style="flex: 1; background: #dc2626;">Удалить</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showDeleteModal(id, name) {
            document.getElementById('deletePropertyId').value = id;
            document.getElementById('deletePropertyName').textContent = name;
            document.getElementById('deleteModal').classList.add('active');
        }

        function hideDeleteModal() {
            document.getElementById('deleteModal').classList.remove('active');
        }

        function toggleOwnerFields() {
            var ownerType = document.getElementById('ownerType').value;
            document.getElementById('stateField').style.display = ownerType === 'state' ? 'block' : 'none';
            document.getElementById('citizenField').style.display = ownerType === 'citizen' ? 'block' : 'none';
            document.getElementById('legalField').style.display = ownerType === 'legal_entity' ? 'block' : 'none';
        }

        function toggleLitera() {
            const literaField = document.querySelector('.litera-field');
            const button = event.target.closest('button');
            
            if (literaField.style.display === 'none' || literaField.style.display === '') {
                literaField.style.display = 'block';
                button.innerHTML = '− Убрать литеру';
            } else {
                literaField.style.display = 'none';
                document.querySelector('input[name="litera"]').value = '';
                button.innerHTML = '+ Добавить литеру';
            }
        }

        // Закрытие модального окна по клику вне его
        window.onclick = function(event) {
            var modal = document.getElementById('deleteModal');
            if (event.target === modal) {
                hideDeleteModal();
            }
        }
    </script>
</body>
</html>