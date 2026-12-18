<?php
// legal_entities.php
// Модуль регистрации юридических лиц с привязкой к CRS

session_start();

// Конфигурация
define('LEGAL_ENTITIES_DIR', 'legal_entities');
define('CITIZENS_DIR', 'citizens');
define('PROPERTIES_DIR', 'properties');
define('LEGAL_ENTITIES_REF_DIR', 'legal_entities'); // Для связи с другими юрлицами
define('LEGAL_ENTITIES_LOGOS_DIR', 'legal_entities/logos'); // Директория для логотипов

// Создание директорий если нет
foreach ([LEGAL_ENTITIES_DIR, CITIZENS_DIR, PROPERTIES_DIR, LEGAL_ENTITIES_LOGOS_DIR] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

// Очистка входных данных
function sanitizeInput($data) {
    return trim($data); // Убираем htmlspecialchars — экранируем ТОЛЬКО при выводе
}

// Генерация уникального ID для юрлица (6 цифр)
function generateLegalEntityId() {
    do {
        $id = str_pad(mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
    } while (file_exists(LEGAL_ENTITIES_DIR . "/$id.json"));
    return $id;
}

// Получение списка всех граждан из CRS
function getAllCitizens() {
    $citizens = [];
    if (is_dir(CITIZENS_DIR)) {
        foreach (glob(CITIZENS_DIR . "/*.json") as $file) {
            $citizen = json_decode(file_get_contents($file), true);
            $citizens[] = $citizen;
        }
    }
    // Сортировка по имени
    usort($citizens, function($a, $b) {
        return strcmp($a['name'] . ' ' . $a['surname'], $b['name'] . ' ' . $b['surname']);
    });
    return $citizens;
}

// Получение списка всех юридических лиц из системы
function getAllLegalEntities() {
    $entities = [];
    if (is_dir(LEGAL_ENTITIES_REF_DIR)) {
        foreach (glob(LEGAL_ENTITIES_REF_DIR . "/*.json") as $file) {
            $entity = json_decode(file_get_contents($file), true);
            $entities[] = $entity;
        }
    }
    // Сортировка по названию
    usort($entities, function($a, $b) {
        return strcmp($a['name'], $b['name']);
    });
    return $entities;
}

// Получение данных гражданина по ID
function getCitizenById($id) {
    $file = CITIZENS_DIR . "/$id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

// Получение данных юрлица по ID
function getLegalEntityById($id) {
    $file = LEGAL_ENTITIES_REF_DIR . "/$id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

// ========== ФУНКЦИИ ДЛЯ РАБОТЫ С ЛОГОТИПАМИ ==========

// Загрузка логотипа для юридического лица
function uploadLogo($entity_id, $file) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
    $max_size = 2 * 1024 * 1024; // 2 MB
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime_type, $allowed_types)) {
        return false;
    }
    
    if ($file['size'] > $max_size) {
        return false;
    }
    
    // Определяем расширение
    $extension = '';
    switch ($mime_type) {
        case 'image/jpeg': $extension = 'jpg'; break;
        case 'image/png': $extension = 'png'; break;
        case 'image/gif': $extension = 'gif'; break;
        case 'image/webp': $extension = 'webp'; break;
        case 'image/svg+xml': $extension = 'svg'; break;
        default: $extension = 'png';
    }
    
    $filename = $entity_id . '.' . $extension;
    $filepath = LEGAL_ENTITIES_LOGOS_DIR . '/' . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        // Обновляем информацию о логотипе в JSON
        $entity_file = LEGAL_ENTITIES_DIR . "/$entity_id.json";
        if (file_exists($entity_file)) {
            $entity = json_decode(file_get_contents($entity_file), true);
            $entity['logo'] = $filename;
            $entity['logo_mime'] = $mime_type;
            $entity['logo_updated'] = date('Y-m-d H:i:s');
            file_put_contents($entity_file, json_encode($entity, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
        return true;
    }
    
    return false;
}

// Удаление логотипа
function deleteLogo($entity_id) {
    $entity_file = LEGAL_ENTITIES_DIR . "/$entity_id.json";
    if (file_exists($entity_file)) {
        $entity = json_decode(file_get_contents($entity_file), true);
        if (isset($entity['logo'])) {
            $logo_path = LEGAL_ENTITIES_LOGOS_DIR . '/' . $entity['logo'];
            if (file_exists($logo_path)) {
                unlink($logo_path);
            }
            unset($entity['logo']);
            unset($entity['logo_mime']);
            unset($entity['logo_updated']);
            file_put_contents($entity_file, json_encode($entity, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
    }
    return true;
}

// Получение пути к логотипу
function getLogoPath($entity) {
    if (isset($entity['logo']) && !empty($entity['logo'])) {
        $logo_path = LEGAL_ENTITIES_LOGOS_DIR . '/' . $entity['logo'];
        if (file_exists($logo_path)) {
            return $logo_path;
        }
    }
    return null;
}

// Получение HTML для отображения логотипа
function renderLogo($entity, $size = 'medium') {
    $logo_path = getLogoPath($entity);
    
    $sizes = [
        'small' => '32px',
        'medium' => '48px',
        'large' => '80px',
        'xlarge' => '120px'
    ];
    
    $px = $sizes[$size] ?? '48px';
    
    if ($logo_path) {
        $timestamp = filemtime($logo_path);
        return '<img src="' . $logo_path . '?t=' . $timestamp . '" alt="Logo" style="width: ' . $px . '; height: ' . $px . '; object-fit: contain; border-radius: 12px;">';
    }
    
    // Иконка-заглушка в зависимости от типа организации
    $icons = [
        'people' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 21v-1a5.5 5.5 0 0 1 5.5-5.5h2a5.5 5.5 0 0 1 5.5 5.5v1"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18.5 14.8a5.5 5.5 0 0 1 3 5v1.2"/></svg>',
        'estate' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/><path d="M17 9V5h3v4"/></svg>',
        'trade' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v12h16V9"/><path d="M3 9a2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 3 0" transform="scale(0.9) translate(1.2 0)"/><path d="M9 21v-6h6v6"/></svg>',
        'state' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>',
        'private' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg>',
        'foreign' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18z"/></svg>',
        'family' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.5" cy="8" r="3"/><circle cx="16.5" cy="8" r="3"/><path d="M2.5 21v-1a5 5 0 0 1 5-5"/><path d="M11.5 21v-1a5 5 0 0 1 10 0v1"/></svg>',
        'small' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><rect x="7" y="11" width="3" height="7"/><rect x="12" y="7" width="3" height="11"/><rect x="17" y="14" width="3" height="4"/></svg>',
        'foreign_manage' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m11 17 2 2a1 1 0 0 0 1.4 0l4.1-4.1a2.1 2.1 0 0 0-3-3L12 15.5"/><path d="m8 14-2.5 2.5a2.1 2.1 0 0 0 3 3L11 17"/><path d="M18 11 14 7l-4 1-3.5-.5L3 10.5l4 4"/><path d="m10.5 8 5 5"/></svg>',
        'political_party' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11.5 3 8h18l-1 3.5V21H4z"/><path d="M4 11.5h16"/><path d="M9 8V4.5A1.5 1.5 0 0 1 10.5 3h3A1.5 1.5 0 0 1 15 4.5V8"/><path d="m8 14 2.5 2.5L16 11"/></svg>',
        'social_movement' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4"/><path d="M5 4h12l-2.5 4L17 12H5"/></svg>',
        'trade_union' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18"/><path d="M8 21h8"/><path d="M4 7h16"/><path d="M6 7 3.5 13a3 3 0 0 0 5 0L6 7z"/><path d="M18 7l-2.5 6a3 3 0 0 0 5 0L18 7z"/><circle cx="12" cy="4" r="1.2"/></svg>',
        'union_people' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>'
    ];
    $icon = $icons[$entity['type']] ?? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg>';
    
    return '<div style="width: ' . $px . '; height: ' . $px . '; background: linear-gradient(135deg, #f0f4fa, #e2e8f0); border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: calc(' . $px . ' * 0.5);">' . $icon . '</div>';
}

// ========== ФУНКЦИИ ДЛЯ ПОЛУЧЕНИЯ СВЯЗАННЫХ ДАННЫХ ==========

// Получение всей недвижимости, принадлежащей юрлицу
function getPropertiesByLegalEntity($entity_id) {
    $properties = [];
    
    if (!is_dir(PROPERTIES_DIR)) {
        return $properties;
    }
    
    foreach (glob(PROPERTIES_DIR . "/*.json") as $file) {
        $property = json_decode(file_get_contents($file), true);
        // Проверяем, является ли юрлицо владельцем
        if (isset($property['owner_type']) && $property['owner_type'] === 'legal_entity' && 
            isset($property['owner_id']) && $property['owner_id'] === $entity_id) {
            $properties[] = $property;
        }
    }
    
    return $properties;
}

// Получение всех дочерних юридических лиц (где это юрлицо является владельцем)
function getChildLegalEntities($entity_id) {
    $children = [];
    
    if (!is_dir(LEGAL_ENTITIES_REF_DIR)) {
        return $children;
    }
    
    foreach (glob(LEGAL_ENTITIES_REF_DIR . "/*.json") as $file) {
        $entity = json_decode(file_get_contents($file), true);
        // Проверяем, является ли это юрлицо владельцем другого юрлица
        if (isset($entity['owner_type']) && $entity['owner_type'] === 'legal' && 
            isset($entity['owner_id']) && $entity['owner_id'] === $entity_id) {
            $children[] = $entity;
        }
    }
    
    return $children;
}

// Получение информации о владельце юрлица
function getOwnerDetails($entity) {
    if (!isset($entity['owner_type']) || !isset($entity['owner_id'])) {
        return null;
    }
    
    if ($entity['owner_type'] === 'state') {
        return [
            'type' => 'state',
            'name' => 'Совет министров Королевства Нэц',
            'id' => 'GOV'
        ];
    } elseif ($entity['owner_type'] === 'regional_government') {
        return [
            'type' => 'regional_government',
            'name' => $entity['owner_name'],
            'id' => $entity['owner_id']
        ];
    } elseif ($entity['owner_type'] === 'citizen') {
        $citizen = getCitizenById($entity['owner_id']);
        if ($citizen) {
            return [
                'type' => 'citizen',
                'name' => $citizen['name'] . ' ' . $citizen['surname'],
                'id' => $citizen['id'],
                'data' => $citizen
            ];
        }
    } elseif ($entity['owner_type'] === 'legal') {
        $legal = getLegalEntityById($entity['owner_id']);
        if ($legal) {
            return [
                'type' => 'legal',
                'name' => $legal['name'],
                'id' => $legal['id'],
                'data' => $legal
            ];
        }
    }
    
    return null;
}

// ========== ФУНКЦИИ ДЛЯ РАБОТЫ СО СТРУКТУРОЙ СОБСТВЕННОСТИ ==========

// Получение структуры собственности (доли владения)
function getOwnershipShares($entity_id) {
    $file = LEGAL_ENTITIES_DIR . "/$entity_id.json";
    if (!file_exists($file)) {
        return [];
    }
    $entity = json_decode(file_get_contents($file), true);
    return $entity['ownership_shares'] ?? [];
}

// Обновление структуры собственности
function updateOwnershipShares($entity_id, $shares) {
    $file = LEGAL_ENTITIES_DIR . "/$entity_id.json";
    if (!file_exists($file)) {
        return false;
    }
    $entity = json_decode(file_get_contents($file), true);
    $entity['ownership_shares'] = $shares;
    $entity['last_updated'] = date('Y-m-d H:i:s');
    file_put_contents($file, json_encode($entity, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return true;
}

// Получение детальной информации о владельцах долей
function getOwnershipShareDetails($entity_id) {
    $shares = getOwnershipShares($entity_id);
    $details = [];
    
    foreach ($shares as $share) {
        $detail = [
            'type' => $share['type'],
            'share' => floatval($share['share']),
            'name' => $share['name'] ?? '',
            'id' => $share['id'] ?? null
        ];
        
        // Получаем дополнительные данные в зависимости от типа
        if ($share['type'] === 'citizen' && !empty($share['id'])) {
            $citizen = getCitizenById($share['id']);
            if ($citizen) {
                $detail['name'] = $citizen['name'] . ' ' . $citizen['surname'];
                $detail['residence'] = $citizen['residence'] ?? '';
            }
        } elseif ($share['type'] === 'legal' && !empty($share['id'])) {
            $legal = getLegalEntityById($share['id']);
            if ($legal) {
                $detail['name'] = $legal['name'];
            }
        } elseif ($share['type'] === 'state') {
            $detail['name'] = 'Совет министров Королевства Нэц';
        } elseif ($share['type'] === 'regional_government') {
            $detail['name'] = $share['name'] ?? 'Правительство региона';
        }
        
        $details[] = $detail;
    }
    
    // Сортируем по доле (от большей к меньшей)
    usort($details, function($a, $b) {
        return $b['share'] <=> $a['share'];
    });
    
    return $details;
}

// Проверка, что сумма долей равна 100%
function validateOwnershipShares($shares) {
    $total = 0;
    foreach ($shares as $share) {
        $total += floatval($share['share']);
    }
    return abs($total - 100) < 0.01; // Допускаем погрешность 0.01%
}

// Получение полной статистики по юрлицу (с учетом структуры собственности)
function getLegalEntityFullStats($entity_id) {
    $entity = getLegalEntityById($entity_id);
    if (!$entity) {
        return null;
    }
    
    $stats = [
        'entity' => $entity,
        'properties' => getPropertiesByLegalEntity($entity_id),
        'child_entities' => getChildLegalEntities($entity_id),
        'owner_details' => getOwnerDetails($entity),
        'ownership_shares' => getOwnershipShareDetails($entity_id),
        'total_properties_value' => 0,
        'total_properties_area' => 0,
        'properties_by_type' => [],
        'properties_by_district' => []
    ];
    
    // Считаем статистику по недвижимости
    foreach ($stats['properties'] as $property) {
        $value = floatval($property['total_cost'] ?? 0);
        $area = floatval($property['area'] ?? 0);
        $stats['total_properties_value'] += $value;
        $stats['total_properties_area'] += $area;
        
        // По типам
        $type = $property['type'] ?? 'Не указан';
        if (!isset($stats['properties_by_type'][$type])) {
            $stats['properties_by_type'][$type] = ['count' => 0, 'value' => 0];
        }
        $stats['properties_by_type'][$type]['count']++;
        $stats['properties_by_type'][$type]['value'] += $value;
        
        // По округам
        $district = $property['district'] ?? 'Не указан';
        if (!isset($stats['properties_by_district'][$district])) {
            $stats['properties_by_district'][$district] = ['count' => 0, 'value' => 0];
        }
        $stats['properties_by_district'][$district]['count']++;
        $stats['properties_by_district'][$district]['value'] += $value;
    }
    
    return $stats;
}

// Регистрация нового юрлица
function registerLegalEntity($data) {
    $entity_id = generateLegalEntityId();
    
    $entity = [
        'id' => $entity_id,
        'registration_date' => date('Y-m-d H:i:s'),
        'name' => $data['name'],
        'name_latin' => $data['name_latin'],
        'type' => $data['type'],
        'activity' => $data['activity'],
        'capital' => $data['capital'],
        'owner_type' => $data['owner_type'],
        'owner_id' => isset($data['owner_id']) ? $data['owner_id'] : null,
        'owner_name' => $data['owner_name'],
        'owner_data' => isset($data['owner_data']) ? $data['owner_data'] : null,
        'address' => $data['address'],
        'status' => 'active',
        'last_updated' => date('Y-m-d H:i:s'),
        'ownership_shares' => [], // Изначально пустая структура собственности
        'logo' => null // Логотип пока отсутствует
    ];
    
    file_put_contents(LEGAL_ENTITIES_DIR . "/$entity_id.json", json_encode($entity, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return $entity_id;
}

// Получение данных юрлица по ID
function getLegalEntity($id) {
    $file = LEGAL_ENTITIES_DIR . "/$id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

// Обновление данных юрлица
function updateLegalEntity($id, $data) {
    $file = LEGAL_ENTITIES_DIR . "/$id.json";
    if (file_exists($file)) {
        $entity = json_decode(file_get_contents($file), true);
        
        // Обновляем только переданные поля
        foreach ($data as $key => $value) {
            if ($value !== null && $value !== '') {
                $entity[$key] = $value;
            }
        }
        
        $entity['last_updated'] = date('Y-m-d H:i:s');
        file_put_contents($file, json_encode($entity, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return true;
    }
    return false;
}

// Удаление юрлица
function deleteLegalEntity($id) {
    $file = LEGAL_ENTITIES_DIR . "/$id.json";
    if (file_exists($file)) {
        // Удаляем логотип, если он есть
        deleteLogo($id);
        unlink($file);
        return true;
    }
    return false;
}

// Поиск юрлиц
function searchLegalEntities($term) {
    $results = [];
    foreach (glob(LEGAL_ENTITIES_DIR . "/*.json") as $file) {
        $entity = json_decode(file_get_contents($file), true);
        if (stripos($entity['name'], $term) !== false || 
            stripos($entity['id'], $term) !== false ||
            stripos($entity['owner_name'], $term) !== false) {
            $results[] = $entity;
        }
    }
    return $results;
}

// Получение отображаемого имени владельца
function getOwnerDisplayName($entity) {
    if ($entity['owner_type'] === 'state') {
        return "Совет министров Королевства Нэц";
    } elseif ($entity['owner_type'] === 'regional_government') {
        return $entity['owner_name'] . " (Правительство региона)";
    } elseif ($entity['owner_type'] === 'citizen' && isset($entity['owner_id'])) {
        $citizen = getCitizenById($entity['owner_id']);
        if ($citizen) {
            return $citizen['name'] . ' ' . $citizen['surname'] . ' (ID: ' . $entity['owner_id'] . ')';
        }
    } elseif ($entity['owner_type'] === 'legal' && isset($entity['owner_id'])) {
        $legal = getLegalEntityById($entity['owner_id']);
        if ($legal) {
            return $legal['name'] . ' (ID: ' . $entity['owner_id'] . ')';
        }
    }
    return $entity['owner_name'];
}

// Обработка POST-запросов
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    
    if ($action === 'register') {
        $owner_type = $_POST['owner_type'];
        $owner_name = '';
        $owner_id = null;
        $owner_data = null;
        
        if ($owner_type === 'state') {
            $owner_name = "Совет министров Королевства Нэц";
            $owner_id = 'GOV';
            $owner_data = ['type' => 'state', 'name' => $owner_name];
        } elseif ($owner_type === 'regional_government') {
            $owner_name = sanitizeInput($_POST['regional_government_name']);
            $owner_id = $owner_name;
            $owner_data = ['type' => 'regional_government', 'name' => $owner_name];
        } elseif ($owner_type === 'citizen' && !empty($_POST['citizen_id'])) {
            $citizen = getCitizenById($_POST['citizen_id']);
            if ($citizen) {
                $owner_name = $citizen['name'] . ' ' . $citizen['surname'];
                $owner_id = $_POST['citizen_id'];
                $owner_data = [
                    'type' => 'citizen',
                    'id' => $owner_id,
                    'name' => $citizen['name'],
                    'surname' => $citizen['surname']
                ];
            }
        } elseif ($owner_type === 'legal' && !empty($_POST['legal_entity_id'])) {
            $legal = getLegalEntityById($_POST['legal_entity_id']);
            if ($legal) {
                $owner_name = $legal['name'];
                $owner_id = $_POST['legal_entity_id'];
                $owner_data = [
                    'type' => 'legal',
                    'id' => $owner_id,
                    'name' => $legal['name']
                ];
            }
        }
        
        $data = [
            'name' => sanitizeInput($_POST['name']),
            'name_latin' => sanitizeInput($_POST['name_latin']),
            'type' => sanitizeInput($_POST['type']),
            'activity' => sanitizeInput($_POST['activity']),
            'capital' => sanitizeInput($_POST['capital']),
            'owner_type' => $owner_type,
            'owner_id' => $owner_id,
            'owner_name' => $owner_name,
            'owner_data' => $owner_data,
            'address' => sanitizeInput($_POST['address'])
        ];
        
        $entity_id = registerLegalEntity($data);
        
        // Обработка загрузки логотипа
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            if (uploadLogo($entity_id, $_FILES['logo'])) {
                $message = "Юридическое лицо успешно зарегистрировано с ID: $entity_id. Логотип загружен.";
            } else {
                $message = "Юридическое лицо успешно зарегистрировано с ID: $entity_id. Не удалось загрузить логотип (неверный формат или размер).";
            }
        } else {
            $message = "Юридическое лицо успешно зарегистрировано с ID: $entity_id";
        }
    }
    
    elseif ($action === 'update') {
        $id = sanitizeInput($_POST['id']);
        $owner_type = $_POST['owner_type'];
        $owner_name = '';
        $owner_id = null;
        $owner_data = null;
        
        if ($owner_type === 'state') {
            $owner_name = "Совет министров Королевства Нэц";
            $owner_id = 'GOV';
            $owner_data = ['type' => 'state', 'name' => $owner_name];
        } elseif ($owner_type === 'regional_government') {
            $owner_name = sanitizeInput($_POST['regional_government_name']);
            $owner_id = $owner_name;
            $owner_data = ['type' => 'regional_government', 'name' => $owner_name];
        } elseif ($owner_type === 'citizen' && !empty($_POST['citizen_id'])) {
            $citizen = getCitizenById($_POST['citizen_id']);
            if ($citizen) {
                $owner_name = $citizen['name'] . ' ' . $citizen['surname'];
                $owner_id = $_POST['citizen_id'];
                $owner_data = [
                    'type' => 'citizen',
                    'id' => $owner_id,
                    'name' => $citizen['name'],
                    'surname' => $citizen['surname']
                ];
            }
        } elseif ($owner_type === 'legal' && !empty($_POST['legal_entity_id'])) {
            $legal = getLegalEntityById($_POST['legal_entity_id']);
            if ($legal) {
                $owner_name = $legal['name'];
                $owner_id = $_POST['legal_entity_id'];
                $owner_data = [
                    'type' => 'legal',
                    'id' => $owner_id,
                    'name' => $legal['name']
                ];
            }
        }
        
        $data = [
            'name' => sanitizeInput($_POST['name']),
            'name_latin' => sanitizeInput($_POST['name_latin']),
            'type' => sanitizeInput($_POST['type']),
            'activity' => sanitizeInput($_POST['activity']),
            'capital' => sanitizeInput($_POST['capital']),
            'owner_type' => $owner_type,
            'owner_id' => $owner_id,
            'owner_name' => $owner_name,
            'owner_data' => $owner_data,
            'address' => sanitizeInput($_POST['address']),
            'status' => isset($_POST['status']) ? sanitizeInput($_POST['status']) : 'active'
        ];
        
        if (updateLegalEntity($id, $data)) {
            // Обработка загрузки нового логотипа
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                if (uploadLogo($id, $_FILES['logo'])) {
                    $message = "Данные обновлены. Логотип загружен.";
                } else {
                    $message = "Данные обновлены. Не удалось загрузить логотип (неверный формат или размер).";
                }
            } else {
                $message = "Данные юридического лица обновлены";
            }
        } else {
            $error = "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Ошибка обновления";
        }
    }
    
    elseif ($action === 'delete') {
        $id = sanitizeInput($_POST['id']);
        if (deleteLegalEntity($id)) {
            $message = "Юридическое лицо удалено";
        } else {
            $error = "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Ошибка удаления";
        }
    }
    
    elseif ($action === 'delete_logo') {
        $id = sanitizeInput($_POST['entity_id']);
        if (deleteLogo($id)) {
            $message = "Логотип удален";
        } else {
            $error = "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Ошибка удаления логотипа";
        }
    }
    
    // Обработка обновления структуры собственности
    elseif ($action === 'update_shares') {
        $id = sanitizeInput($_POST['entity_id']);
        $shares = [];
        
        // Собираем доли из формы
        $share_types = $_POST['share_type'] ?? [];
        $share_ids = $_POST['share_id'] ?? [];
        $share_names = $_POST['share_name'] ?? [];
        $share_percents = $_POST['share_percent'] ?? [];
        
        for ($i = 0; $i < count($share_types); $i++) {
            if (!empty($share_types[$i]) && !empty($share_percents[$i]) && floatval($share_percents[$i]) > 0) {
                $share = [
                    'type' => $share_types[$i],
                    'share' => floatval($share_percents[$i])
                ];
                
                if ($share_types[$i] === 'citizen' && !empty($share_ids[$i])) {
                    $share['id'] = $share_ids[$i];
                    $citizen = getCitizenById($share_ids[$i]);
                    $share['name'] = $citizen ? $citizen['name'] . ' ' . $citizen['surname'] : $share_names[$i];
                } elseif ($share_types[$i] === 'legal' && !empty($share_ids[$i])) {
                    $share['id'] = $share_ids[$i];
                    $legal = getLegalEntityById($share_ids[$i]);
                    $share['name'] = $legal ? $legal['name'] : $share_names[$i];
                } elseif ($share_types[$i] === 'state') {
                    $share['name'] = 'Совет министров Королевства Нэц';
                } elseif ($share_types[$i] === 'regional_government') {
                    $share['name'] = $share_names[$i];
                } else {
                    $share['name'] = $share_names[$i];
                }
                
                $shares[] = $share;
            }
        }
        
        if (validateOwnershipShares($shares)) {
            if (updateOwnershipShares($id, $shares)) {
                $message = "Структура собственности успешно обновлена";
            } else {
                $error = "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Ошибка при сохранении структуры собственности";
            }
        } else {
            $error = "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Сумма долей должна составлять 100% (текущая сумма: " . array_sum(array_column($shares, 'share')) . "%)";
        }
    }
}

// Определение текущего действия
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$entities = getAllLegalEntities();
$citizens = getAllCitizens();
$legal_entities_ref = getAllLegalEntities();

// Массивы для преобразования кодов в тексты
$typeLabels = [
    'people' => 'Народное предприятие',
    'estate' => 'Народное имение',
    'trade' => 'Торговая организация',
    'state' => 'Предприятие с государственным участием',
    'private' => 'Частное предприятие',
    'foreign' => 'Предприятие с иностранным капиталом',
    'family' => 'Семейное предприятие',
    'small' => 'Малое предприятие',
    'foreign_manage' => 'Предприятие с иностранным управлением',
    'political_party' => 'Политическая партия',
    'social_movement' => 'Общественное движение',
    'trade_union' => 'Профсоюз',
    'union_people' => 'Объединение народных предприятий'
];

$ownerTypeLabels = [
    'state' => 'Государство',
    'regional_government' => 'Правительство региона',
    'legal' => 'Юридическое лицо',
    'citizen' => 'Гражданин'
];

$shareTypeLabels = [
    'state' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Государство',
    'regional_government' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Правительство региона',
    'citizen' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Гражданин',
    'legal' => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg> Юридическое лицо'
];

// Функция для получения названия округа (из properties.php)
function getDistrictName($district_key) {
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
    return $districts[$district_key] ?? 'Неизвестный округ';
}

// Функция для отображения диаграммы структуры собственности
function renderOwnershipChart($shares) {
    if (empty($shares)) {
        return '<div style="background: #f1f5f9; border-radius: 12px; padding: 20px; text-align: center; color: #64748b;">Структура собственности не указана</div>';
    }
    
    $colors = [
        'state' => '#3b82f6',
        'regional_government' => '#8b5cf6',
        'citizen' => '#10b981',
        'legal' => '#f59e0b'
    ];
    
    $html = '<div style="margin-top: 16px;">';
    $html .= '<div style="display: flex; height: 32px; border-radius: 16px; overflow: hidden; box-shadow: inset 0 1px 2px rgba(0,0,0,0.05);">';
    
    $position = 0;
    foreach ($shares as $share) {
        $width = $share['share'];
        $color = $colors[$share['type']] ?? '#94a3b8';
        $tooltip = htmlspecialchars($share['name']) . ' — ' . $share['share'] . '%';
        $html .= '<div style="width: ' . $width . '%; background: ' . $color . '; transition: all 0.2s; cursor: help;" title="' . $tooltip . '"></div>';
    }
    
    $html .= '</div>';
    $html .= '<div style="display: flex; flex-wrap: wrap; gap: 16px; margin-top: 16px;">';
    
    foreach ($shares as $share) {
        $color = $colors[$share['type']] ?? '#94a3b8';
        $icon = $share['type'] === 'state' ? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>' : ($share['type'] === 'regional_government' ? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg>' : ($share['type'] === 'citizen' ? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg>' : '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg>'));
        $html .= '<div style="display: flex; align-items: center; gap: 8px; background: #f8fafc; padding: 6px 12px; border-radius: 20px;">';
        $html .= '<div style="width: 12px; height: 12px; background: ' . $color . '; border-radius: 3px;"></div>';
        $html .= '<span style="font-size: 13px;">' . $icon . ' ' . htmlspecialchars($share['name']) . '</span>';
        $html .= '<span style="font-weight: 700; color: #1e293b;">' . $share['share'] . '%</span>';
        $html .= '</div>';
    }
    
    $html .= '</div></div>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRS · Управление юридическими лицами</title>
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

        .btn-danger {
            background: #ef4444;
            color: white;
        }
        
        .btn-danger:hover {
            background: #dc2626;
        }

        /* Entity Grid */
        .entity-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 20px;
            margin: 24px 0;
        }

        .entity-card {
            background: white;
            border-radius: 20px;
            border: 1px solid #e9edf2;
            overflow: hidden;
            transition: all 0.2s;
        }

        .entity-card:hover {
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

        .entity-icon {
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

        .entity-main h3 {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .entity-id {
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
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .owner-badge.state {
            background: #e3f2fd;
            color: #0d47a1;
        }

        .owner-badge.regional_government {
            background: #ede9fe;
            color: #5b21b6;
        }

        .owner-badge.citizen {
            background: #e8f5e9;
            color: #1b5e20;
        }

        .owner-badge.legal {
            background: #fff3e0;
            color: #e65100;
        }

        .activity-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }

        .activity-tag {
            background: #f0f4fa;
            padding: 4px 10px;
            border-radius: 16px;
            font-size: 12px;
            color: #1a4d8c;
        }

        .card-footer {
            padding: 16px 20px;
            background: #f8fafc;
            border-top: 1px solid #e9edf2;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .entity-status {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #22c55e;
        }

        .status-dot.inactive {
            background: #ef4444;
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

        input[type="file"].form-control {
            padding: 8px;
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

        /* Owner select sections */
        .owner-section {
            display: none;
            margin-top: 10px;
        }

        .owner-section.active {
            display: block;
        }

        .owner-info {
            background: #f8fafc;
            border-radius: 12px;
            padding: 16px;
            margin-top: 10px;
            border-left: 3px solid #1a4d8c;
        }

        /* Entity View Styles */
        .entity-view-container {
            background: white;
            border-radius: 24px;
            border: 1px solid #e9edf2;
            overflow: hidden;
            margin: 24px 0;
        }

        .entity-view-header {
            background: linear-gradient(135deg, #1a4d8c, #0f3a6b);
            color: white;
            padding: 32px;
            display: flex;
            align-items: center;
            gap: 24px;
            flex-wrap: wrap;
        }

        .entity-view-icon {
            width: 80px;
            height: 80px;
            background: rgba(255,255,255,0.2);
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
        }

        .entity-view-title h1 {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .entity-view-title p {
            font-size: 16px;
            opacity: 0.9;
        }

        .entity-view-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            padding: 24px;
            background: #f8fafc;
            border-bottom: 1px solid #e9edf2;
        }

        .entity-stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e9edf2;
        }

        .entity-stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1a4d8c;
            margin-bottom: 4px;
        }

        .entity-stat-label {
            font-size: 14px;
            color: #64748b;
        }

        .entity-stat-sub {
            font-size: 13px;
            color: #10b981;
            margin-top: 8px;
        }

        .entity-view-section {
            padding: 32px;
            border-bottom: 1px solid #e9edf2;
        }

        .entity-view-section:last-child {
            border-bottom: none;
        }

        .entity-view-section h2 {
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

        .property-card {
            background: white;
            border: 1px solid #e9edf2;
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 12px;
            transition: all 0.2s;
        }

        .property-card:hover {
            border-color: #1a4d8c;
            box-shadow: 0 4px 12px rgba(26, 77, 140, 0.1);
        }

        .property-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .property-card-title {
            font-size: 16px;
            font-weight: 600;
            color: #1e293b;
        }

        .property-card-price {
            font-size: 18px;
            font-weight: 700;
            color: #1a4d8c;
        }

        .property-card-details {
            display: flex;
            gap: 16px;
            font-size: 13px;
            color: #64748b;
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

        /* Logo upload preview */
        .logo-preview {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-top: 12px;
            padding: 12px;
            background: #f8fafc;
            border-radius: 12px;
        }
        
        .current-logo {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .logo-actions {
            display: flex;
            gap: 8px;
            margin-left: auto;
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
        
        /* Share Entry Styles */
        .share-entry {
            background: #f8fafc;
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 12px;
            border: 1px solid #e9edf2;
        }
        
        .share-entry-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }
        
        .share-entry-title {
            font-weight: 600;
            font-size: 14px;
            color: #64748b;
        }
        
        .btn-remove-share {
            background: none;
            border: none;
            color: #ef4444;
            cursor: pointer;
            font-size: 18px;
            padding: 4px 8px;
            border-radius: 8px;
        }
        
        .btn-remove-share:hover {
            background: #fee2e2;
        }
        
        .btn-add-share {
            background: #f1f5f9;
            border: 1px dashed #cbd5e1;
            padding: 12px;
            border-radius: 12px;
            width: 100%;
            text-align: center;
            cursor: pointer;
            color: #1a4d8c;
            font-weight: 500;
            margin-top: 8px;
        }
        
        .btn-add-share:hover {
            background: #e2e8f0;
            border-color: #1a4d8c;
        }
        
        .share-summary {
            margin-top: 16px;
            padding: 12px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
        }
        
        .share-summary.valid {
            background: #d1fae5;
            color: #065f46;
        }
        
        .share-summary.invalid {
            background: #fee2e2;
            color: #991b1b;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            .form-group.full-width {
                grid-column: span 1;
            }
            .entity-grid {
                grid-template-columns: 1fr;
            }
            .hero {
                padding: 24px;
            }
            .stats-grid {
                width: 100%;
                justify-content: space-around;
            }
            .entity-view-header {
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
                <div class="logo-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg></div>
                <div class="logo-text">Legal Entities <span>· Управление юрлицами</span></div>
            </div>
            <div class="nav-links">
                <a href="?action=list" class="nav-link <?php echo $action === 'list' ? 'active' : ''; ?>">Список</a>
                <a href="?action=register" class="nav-link <?php echo $action === 'register' ? 'active' : ''; ?>">Регистрация</a>
                <a href="?action=search" class="nav-link <?php echo $action === 'search' ? 'active' : ''; ?>">Поиск</a>
                <a href="index.php" class="nav-link back-home">← На главную CRS</a>
            </div>
        </div>
    </div>

    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-success"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo preg_match('/не найден|Неверный|ошибк|Ошибка|отказ|нельзя|недостаточно|некоррект/i', $message) ? '<path d="M18 6 6 18"/><path d="M6 6l12 12"/>' : '<path d="M20 6 9 17l-5-5"/>'; ?></svg><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($action === 'list'): ?>
            <!-- Hero Section -->
            <div class="hero">
                <div class="hero-content">
                    <h1>Реестр юридических лиц</h1>
                    <p>Управление организациями всех форм собственности, включая политические партии, общественные движения и профсоюзы</p>
                </div>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo count($entities); ?></div>
                        <div class="stat-label">Всего юрлиц</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number">
                            <?php 
                            $active = 0;
                            foreach ($entities as $e) {
                                if (isset($e['status']) && $e['status'] === 'active') {
                                    $active++;
                                }
                            }
                            echo $active;
                            ?>
                        </div>
                        <div class="stat-label">Активных</div>
                    </div>
                </div>
            </div>

            <div class="section-header">
                <h2 class="section-title">Зарегистрированные юридические лица</h2>
                <a href="?action=register" class="btn btn-primary"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Регистрация нового</a>
            </div>

            <?php if (empty($entities)): ?>
                <div style="text-align: center; padding: 60px; background: white; border-radius: 24px; border: 1px solid #e9edf2;">
                    <div style="margin-bottom: 16px; color: #94a3b8;"><svg class="ico" style="width: 48px; height: 48px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg></div>
                    <h3 style="margin-bottom: 8px;">Нет зарегистрированных юрлиц</h3>
                    <p style="color: #64748b; margin-bottom: 24px;">Начните с регистрации первого юридического лица</p>
                    <a href="?action=register" class="btn btn-primary">Зарегистрировать</a>
                </div>
            <?php else: ?>
                <div class="entity-grid">
                    <?php foreach ($entities as $entity): ?>
                        <div class="entity-card">
                            <div class="card-header">
                                <div class="entity-icon">
                                    <?php echo renderLogo($entity, 'medium'); ?>
                                </div>
                                <div class="entity-main">
                                    <h3><?php echo html_entity_decode($entity['name']); ?></h3>
                                    <span class="entity-id">ID: <?php echo $entity['id']; ?></span>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="info-row">
                                    <span class="info-label">Тип</span>
                                    <span class="info-value">
                                        <span class="type-badge">
                                            <?php 
                                            echo isset($typeLabels[$entity['type']]) ? $typeLabels[$entity['type']] : $entity['type'];
                                            ?>
                                        </span>
                                    </span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Капитал</span>
                                    <span class="info-value"><?php echo htmlspecialchars($entity['capital']); ?></span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Владелец</span>
                                    <span class="info-value">
                                        <span class="owner-badge <?php echo $entity['owner_type']; ?>">
                                            <?php 
                                            if ($entity['owner_type'] === 'state') {
                                                echo "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Государство";
                                            } elseif ($entity['owner_type'] === 'regional_government') {
                                                echo "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Правительство региона";
                                            } elseif ($entity['owner_type'] === 'citizen') {
                                                echo "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Гражданин";
                                            } else {
                                                echo "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg> Юрлицо";
                                            }
                                            ?>
                                        </span>
                                    </span>
                                </div>
                                <div class="info-row">
                                    <span class="info-label">Адрес</span>
                                    <span class="info-value"><?php echo htmlspecialchars($entity['address']); ?></span>
                                </div>
                            </div>
                            <div class="card-footer">
                                <div class="entity-status">
                                    <span class="status-dot <?php echo (isset($entity['status']) && $entity['status'] === 'inactive') ? 'inactive' : ''; ?>"></span>
                                    <span><?php echo (!isset($entity['status']) || $entity['status'] === 'active') ? 'Активно' : 'Неактивно'; ?></span>
                                </div>
                                <div class="action-buttons">
                                    <a href="?action=view&id=<?php echo $entity['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg></a>
                                    <a href="?action=edit&id=<?php echo $entity['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a>
                                    <button onclick="showDeleteModal('<?php echo $entity['id']; ?>', '<?php echo html_entity_decode($entity['name']); ?>')" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($action === 'view' && isset($_GET['id'])): ?>
            <?php 
            $stats = getLegalEntityFullStats(sanitizeInput($_GET['id']));
            $entity = $stats ? $stats['entity'] : null;
            if ($entity): 
            ?>
            <div class="back-button">
                <a href="?action=list" class="btn btn-outline">← Назад к списку</a>
            </div>

            <div class="entity-view-container">
                <!-- Header -->
                <div class="entity-view-header">
                    <div class="entity-view-icon">
                        <?php echo renderLogo($entity, 'large'); ?>
                    </div>
                    <div class="entity-view-title">
                        <h1><?php echo html_entity_decode($entity['name']); ?></h1>
                        <p>ID: <?php echo $entity['id']; ?> · Зарегистрировано: <?php echo date('d.m.Y', strtotime($entity['registration_date'])); ?></p>
                    </div>
                </div>

                <!-- Stats -->
                <div class="entity-view-stats">
                    <div class="entity-stat-card">
                        <div class="entity-stat-value"><?php echo count($stats['properties']); ?></div>
                        <div class="entity-stat-label">Объектов недвижимости</div>
                        <?php if ($stats['total_properties_value'] > 0): ?>
                        <div class="entity-stat-sub">на сумму <?php echo number_format($stats['total_properties_value'], 0, '', ' '); ?> чякө</div>
                        <?php endif; ?>
                    </div>
                    <div class="entity-stat-card">
                        <div class="entity-stat-value"><?php echo count($stats['child_entities']); ?></div>
                        <div class="entity-stat-label">Дочерних компаний</div>
                    </div>
                    <div class="entity-stat-card">
                        <div class="entity-stat-value"><?php echo number_format($stats['total_properties_area'], 0, '', ' '); ?> м²</div>
                        <div class="entity-stat-label">Общая площадь</div>
                    </div>
                </div>

                <!-- Основная информация -->
                <div class="entity-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9z"/><path d="M15 4.5h2a2 2 0 0 1 2 2V20a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2h2"/><path d="M9 11.5h6"/><path d="M9 15.5h6"/></svg> Основная информация</h2>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-item-label">Полное наименование</span>
                            <span class="info-item-value"><?php echo html_entity_decode($entity['name']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Наименование латиницей</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($entity['name_latin']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Тип организации</span>
                            <span class="info-item-value">
                                <span class="badge badge-primary"><?php echo $typeLabels[$entity['type']] ?? $entity['type']; ?></span>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Капитал</span>
                            <span class="info-item-value"><?php echo htmlspecialchars($entity['capital']); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Статус</span>
                            <span class="info-item-value">
                                <span class="badge <?php echo (!isset($entity['status']) || $entity['status'] === 'active') ? 'badge-success' : 'badge-warning'; ?>">
                                    <?php echo (!isset($entity['status']) || $entity['status'] === 'active') ? 'Активно' : 'Неактивно'; ?>
                                </span>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Дата регистрации</span>
                            <span class="info-item-value"><?php echo date('d.m.Y H:i', strtotime($entity['registration_date'])); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Логотип</span>
                            <span class="info-item-value">
                                <?php echo renderLogo($entity, 'xlarge'); ?>
                                <?php if (getLogoPath($entity)): ?>
                                <div style="margin-top: 8px;">
                                    <a href="?action=edit&id=<?php echo $entity['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Сменить логотип</a>
                                </div>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Деятельность -->
                <div class="entity-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><rect x="7" y="11" width="3" height="7"/><rect x="12" y="7" width="3" height="11"/><rect x="17" y="14" width="3" height="4"/></svg> Деятельность</h2>
                    <div class="info-item" style="margin-bottom: 16px;">
                        <span class="info-item-label">Виды деятельности</span>
                        <div class="activity-tags" style="margin-top: 8px;">
                            <?php 
                            $activities = explode(',', $entity['activity']);
                            foreach ($activities as $act): 
                                $act = trim($act);
                                if (!empty($act)):
                            ?>
                                <span class="activity-tag"><?php echo htmlspecialchars($act); ?></span>
                            <?php 
                                endif;
                            endforeach; 
                            ?>
                        </div>
                    </div>
                </div>

                <!-- Владелец -->
                <div class="entity-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Владелец</h2>
                    <?php if ($stats['owner_details']): ?>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-item-label">Тип владельца</span>
                            <span class="info-item-value">
                                <span class="owner-badge <?php echo $stats['owner_details']['type']; ?>">
                                    <?php 
                                    if ($stats['owner_details']['type'] === 'state') echo '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Государство';
                                    elseif ($stats['owner_details']['type'] === 'regional_government') echo '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Правительство региона';
                                    elseif ($stats['owner_details']['type'] === 'citizen') echo '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Гражданин';
                                    else echo '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg> Юридическое лицо';
                                    ?>
                                </span>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-item-label">Наименование</span>
                            <span class="info-item-value">
                                <?php echo htmlspecialchars($stats['owner_details']['name']); ?>
                                <?php if ($stats['owner_details']['id'] !== 'GOV'): ?>
                                <br><small style="color: #64748b;">ID: <?php echo $stats['owner_details']['id']; ?></small>
                                <?php endif; ?>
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
                    <?php else: ?>
                    <p class="text-muted">Информация о владельце отсутствует</p>
                    <?php endif; ?>
                </div>
                
                <!-- Структура собственности -->
                <div class="entity-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><rect x="7" y="11" width="3" height="7"/><rect x="12" y="7" width="3" height="11"/><rect x="17" y="14" width="3" height="4"/></svg> Структура собственности</h2>
                    <div style="margin-bottom: 20px;">
                        <p style="color: #64748b; font-size: 14px; margin-bottom: 16px;">
                            Распределение долей владения между государством, гражданами и юридическими лицами
                        </p>
                        <?php echo renderOwnershipChart($stats['ownership_shares']); ?>
                    </div>
                    
                    <div style="margin-top: 24px; text-align: right;">
                        <a href="?action=shares&id=<?php echo $entity['id']; ?>" class="btn btn-outline"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактировать структуру собственности</a>
                    </div>
                </div>

                <!-- Адрес -->
                <div class="entity-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> Адрес</h2>
                    <div class="info-item">
                        <span class="info-item-label">Юридический адрес</span>
                        <span class="info-item-value"><?php echo htmlspecialchars($entity['address']); ?></span>
                    </div>
                </div>

                <!-- Недвижимость -->
                <div class="entity-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg> Недвижимость в собственности</h2>
                    <?php if (!empty($stats['properties'])): ?>
                        <?php foreach ($stats['properties'] as $property): ?>
                        <div class="property-card">
                            <div class="property-card-header">
                                <span class="property-card-title"><?php echo htmlspecialchars($property['name'] ?? 'Без названия'); ?></span>
                                <span class="property-card-price"><?php echo number_format($property['total_cost'] ?? 0, 0, '', ' '); ?> чякө</span>
                            </div>
                            <div class="property-card-details">
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo htmlspecialchars($property['address'] ?? 'Адрес не указан'); ?></span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20 20 3l1 17z" transform="translate(-0.5 0.5) scale(0.95)"/><path d="M8 20v-3"/><path d="M12 20v-3"/><path d="M16 20v-3"/></svg> <?php echo $property['area'] ?? 0; ?> м²</span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12.5V5a2 2 0 0 1 2-2h7.5L21 11.5 12.5 20 3 12.5z" transform="scale(0.95) translate(0.8 0.8)"/><circle cx="8" cy="8" r="1.5"/></svg> <?php echo htmlspecialchars($property['type'] ?? 'Не указан'); ?></span>
                                <?php if (!empty($property['district'])): ?>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 4-6 2v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14"/><path d="M15 6v14"/></svg> <?php echo getDistrictName($property['district']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div style="margin-top: 12px; text-align: right;">
                                <a href="properties.php?action=view_property&property_id=<?php echo $property['id']; ?>" class="btn btn-outline btn-sm" target="_blank">Подробнее</a>
                            </div>
                        </div>
                        <?php endforeach; ?>

                        <?php if (!empty($stats['properties_by_type'])): ?>
                        <div style="margin-top: 24px;">
                            <h3 style="font-size: 16px; font-weight: 600; margin-bottom: 16px;">Распределение по типам</h3>
                            <div class="info-grid">
                                <?php foreach ($stats['properties_by_type'] as $type => $data): ?>
                                <div class="info-item">
                                    <span class="info-item-label"><?php echo htmlspecialchars($type); ?></span>
                                    <span class="info-item-value"><?php echo $data['count']; ?> объектов · <?php echo number_format($data['value'], 0, '', ' '); ?> чякө</span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted">Нет зарегистрированной недвижимости</p>
                    <?php endif; ?>
                </div>

                <!-- Дочерние компании -->
                <?php if (!empty($stats['child_entities'])): ?>
                <div class="entity-view-section">
                    <h2><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg> Дочерние компании</h2>
                    <?php foreach ($stats['child_entities'] as $child): ?>
                    <div class="property-card">
                        <div class="property-card-header">
                            <span class="property-card-title"><?php echo htmlspecialchars($child['name']); ?></span>
                            <span class="badge badge-info"><?php echo $typeLabels[$child['type']] ?? $child['type']; ?></span>
                        </div>
                        <div class="property-card-details">
                            <span>ID: <?php echo $child['id']; ?></span>
                            <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo htmlspecialchars($child['address']); ?></span>
                        </div>
                        <div style="margin-top: 12px; text-align: right;">
                            <a href="?action=view&id=<?php echo $child['id']; ?>" class="btn btn-outline btn-sm">Перейти</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Действия -->
                <div class="entity-view-section" style="background: #f8fafc;">
                    <div style="display: flex; gap: 12px; justify-content: flex-end;">
                        <a href="?action=edit&id=<?php echo $entity['id']; ?>" class="btn btn-primary"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактировать</a>
                        <button onclick="showDeleteModal('<?php echo $entity['id']; ?>', '<?php echo html_entity_decode($entity['name']); ?>')" class="btn btn-outline"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg> Удалить</button>
                    </div>
                </div>
            </div>
            <?php else: ?>
                <div class="alert alert-error">Юридическое лицо не найдено</div>
            <?php endif; ?>
            
        <?php elseif ($action === 'shares' && isset($_GET['id'])): ?>
            <?php 
            $entity = getLegalEntity($_GET['id']);
            $current_shares = getOwnershipShares($_GET['id']);
            $share_details = getOwnershipShareDetails($_GET['id']);
            if ($entity): 
            ?>
            <div class="form-container" style="max-width: 900px;">
                <div class="form-title">
                    Структура собственности: <?php echo html_entity_decode($entity['name']); ?>
                </div>
                <p style="color: #64748b; margin-bottom: 24px;">
                    Укажите, кому принадлежат доли в этом юридическом лице. Сумма всех долей должна составлять 100%.
                </p>
                
                <form method="post" id="sharesForm" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_shares">
                    <input type="hidden" name="entity_id" value="<?php echo $entity['id']; ?>">
                    
                    <div id="sharesContainer">
                        <?php if (empty($current_shares)): ?>
                            <!-- Пустая строка по умолчанию -->
                            <div class="share-entry" data-index="0">
                                <div class="share-entry-header">
                                    <span class="share-entry-title">Доля #1</span>
                                    <button type="button" class="btn-remove-share" onclick="removeShareEntry(this)" style="display: none;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
                                </div>
                                <div class="form-grid" style="margin-bottom: 0;">
                                    <div class="form-group">
                                        <label class="form-label">Тип владельца</label>
                                        <select name="share_type[]" class="form-control" onchange="toggleShareIdField(this)">
                                            <option value="">-- Выберите --</option>
                                            <option value="state"> Государство</option>
                                            <option value="regional_government"> Правительство региона</option>
                                            <option value="citizen"> Гражданин</option>
                                            <option value="legal"> Юридическое лицо</option>
                                        </select>
                                    </div>
                                    <div class="form-group share-id-group" style="display: none;">
                                        <label class="form-label">Выбрать из списка</label>
                                        <select name="share_id[]" class="form-control">
                                            <option value="">-- Выберите --</option>
                                        </select>
                                    </div>
                                    <div class="form-group share-name-group">
                                        <label class="form-label">Наименование</label>
                                        <input type="text" name="share_name[]" class="form-control" placeholder="Наименование владельца">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Доля (%)</label>
                                        <input type="number" name="share_percent[]" class="form-control" step="0.01" min="0" max="100" placeholder="0.00">
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($current_shares as $index => $share): ?>
                            <div class="share-entry" data-index="<?php echo $index; ?>">
                                <div class="share-entry-header">
                                    <span class="share-entry-title">Доля #<?php echo $index + 1; ?></span>
                                    <button type="button" class="btn-remove-share" onclick="removeShareEntry(this)"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
                                </div>
                                <div class="form-grid" style="margin-bottom: 0;">
                                    <div class="form-group">
                                        <label class="form-label">Тип владельца</label>
                                        <select name="share_type[]" class="form-control" onchange="toggleShareIdField(this)">
                                            <option value="">-- Выберите --</option>
                                            <option value="state" <?php echo $share['type'] === 'state' ? 'selected' : ''; ?>> Государство</option>
                                            <option value="regional_government" <?php echo $share['type'] === 'regional_government' ? 'selected' : ''; ?>> Правительство региона</option>
                                            <option value="citizen" <?php echo $share['type'] === 'citizen' ? 'selected' : ''; ?>> Гражданин</option>
                                            <option value="legal" <?php echo $share['type'] === 'legal' ? 'selected' : ''; ?>> Юридическое лицо</option>
                                        </select>
                                    </div>
                                    <div class="form-group share-id-group" style="display: <?php echo ($share['type'] !== 'state' && $share['type'] !== 'regional_government' && !empty($share['id'])) ? 'block' : 'none'; ?>;">
                                        <label class="form-label">Выбрать из списка</label>
                                        <select name="share_id[]" class="form-control">
                                            <option value="">-- Выберите --</option>
                                            <?php if ($share['type'] === 'citizen'): ?>
                                                <?php foreach ($citizens as $citizen): ?>
                                                    <option value="<?php echo $citizen['id']; ?>" <?php echo ($share['id'] == $citizen['id']) ? 'selected' : ''; ?>>
                                                        <?php echo $citizen['name'] . ' ' . $citizen['surname'] . ' (ID: ' . $citizen['id'] . ')'; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            <?php elseif ($share['type'] === 'legal'): ?>
                                                <?php foreach ($legal_entities_ref as $legal): ?>
                                                    <?php if ($legal['id'] != $entity['id']): // Нельзя указывать самого себя ?>
                                                    <option value="<?php echo $legal['id']; ?>" <?php echo ($share['id'] == $legal['id']) ? 'selected' : ''; ?>>
                                                        <?php echo $legal['name'] . ' (ID: ' . $legal['id'] . ')'; ?>
                                                    </option>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                    <div class="form-group share-name-group">
                                        <label class="form-label">Наименование</label>
                                        <input type="text" name="share_name[]" class="form-control" value="<?php echo htmlspecialchars($share['name'] ?? ''); ?>" placeholder="Наименование владельца">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Доля (%)</label>
                                        <input type="number" name="share_percent[]" class="form-control" step="0.01" min="0" max="100" value="<?php echo $share['share']; ?>" placeholder="0.00">
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <button type="button" class="btn-add-share" onclick="addShareEntry()">+ Добавить долю</button>
                    
                    <div id="shareTotalWarning" class="share-summary" style="margin-top: 20px;">
                        <!-- Сумма будет отображаться через JS -->
                    </div>
                    
                    <div style="display: flex; gap: 12px; margin-top: 24px;">
                        <button type="submit" class="btn-submit" style="flex: 1;">Сохранить структуру собственности</button>
                        <a href="?action=view&id=<?php echo $entity['id']; ?>" class="btn btn-outline" style="flex: 0.3; text-align: center;">Отмена</a>
                    </div>
                </form>
            </div>
            
            <script>
                // Функция для добавления новой доли
                function addShareEntry() {
                    const container = document.getElementById('sharesContainer');
                    const index = container.children.length;
                    const newEntry = document.createElement('div');
                    newEntry.className = 'share-entry';
                    newEntry.setAttribute('data-index', index);
                    newEntry.innerHTML = `
                        <div class="share-entry-header">
                            <span class="share-entry-title">Доля #${index + 1}</span>
                            <button type="button" class="btn-remove-share" onclick="removeShareEntry(this)"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg></button>
                        </div>
                        <div class="form-grid" style="margin-bottom: 0;">
                            <div class="form-group">
                                <label class="form-label">Тип владельца</label>
                                <select name="share_type[]" class="form-control" onchange="toggleShareIdField(this)">
                                    <option value="">-- Выберите --</option>
                                    <option value="state"> Государство</option>
                                    <option value="regional_government"> Правительство региона</option>
                                    <option value="citizen"> Гражданин</option>
                                    <option value="legal"> Юридическое лицо</option>
                                </select>
                            </div>
                            <div class="form-group share-id-group" style="display: none;">
                                <label class="form-label">Выбрать из списка</label>
                                <select name="share_id[]" class="form-control">
                                    <option value="">-- Выберите --</option>
                                </select>
                            </div>
                            <div class="form-group share-name-group">
                                <label class="form-label">Наименование</label>
                                <input type="text" name="share_name[]" class="form-control" placeholder="Наименование владельца">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Доля (%)</label>
                                <input type="number" name="share_percent[]" class="form-control" step="0.01" min="0" max="100" placeholder="0.00" onchange="updateTotal()" onkeyup="updateTotal()">
                            </div>
                        </div>
                    `;
                    container.appendChild(newEntry);
                    updateTotal();
                }
                
                // Функция для удаления доли
                function removeShareEntry(button) {
                    const entry = button.closest('.share-entry');
                    if (entry) {
                        entry.remove();
                        // Обновляем заголовки
                        const entries = document.querySelectorAll('.share-entry');
                        entries.forEach((entry, idx) => {
                            const title = entry.querySelector('.share-entry-title');
                            if (title) {
                                title.textContent = `Доля #${idx + 1}`;
                            }
                        });
                        updateTotal();
                    }
                }
                
                // Переключение поля ID в зависимости от типа
                function toggleShareIdField(select) {
                    const entry = select.closest('.share-entry');
                    const type = select.value;
                    const idGroup = entry.querySelector('.share-id-group');
                    const nameGroup = entry.querySelector('.share-name-group');
                    const idSelect = idGroup ? idGroup.querySelector('select') : null;
                    const nameInput = nameGroup ? nameGroup.querySelector('input') : null;
                    
                    if (type === 'state') {
                        if (idGroup) idGroup.style.display = 'none';
                        if (nameGroup) {
                            nameGroup.style.display = 'block';
                            if (nameInput) {
                                nameInput.value = 'Совет министров Королевства Нэц';
                                nameInput.disabled = true;
                            }
                        }
                    } else if (type === 'regional_government') {
                        if (idGroup) idGroup.style.display = 'none';
                        if (nameGroup) {
                            nameGroup.style.display = 'block';
                            if (nameInput) {
                                nameInput.value = '';
                                nameInput.disabled = false;
                                nameInput.placeholder = 'Название региона (например: Правительство Москвы)';
                            }
                        }
                    } else if (type === 'citizen') {
                        if (idGroup) {
                            idGroup.style.display = 'block';
                            // Очищаем и загружаем список граждан
                            if (idSelect) {
                                idSelect.innerHTML = '<option value="">-- Выберите гражданина --</option>';
                                <?php foreach ($citizens as $citizen): ?>
                                idSelect.add(new Option('<?php echo addslashes($citizen['name'] . ' ' . $citizen['surname'] . ' (ID: ' . $citizen['id'] . ')'); ?>', '<?php echo $citizen['id']; ?>'));
                                <?php endforeach; ?>
                            }
                        }
                        if (nameGroup) {
                            nameGroup.style.display = 'block';
                            if (nameInput) {
                                nameInput.disabled = false;
                                nameInput.value = '';
                                nameInput.placeholder = 'Наименование владельца';
                            }
                        }
                    } else if (type === 'legal') {
                        if (idGroup) {
                            idGroup.style.display = 'block';
                            // Очищаем и загружаем список юридических лиц (кроме текущего)
                            if (idSelect) {
                                idSelect.innerHTML = '<option value="">-- Выберите юрлицо --</option>';
                                <?php foreach ($legal_entities_ref as $legal): 
                                    if ($legal['id'] != $entity['id']): ?>
                                idSelect.add(new Option('<?php echo addslashes($legal['name'] . ' (ID: ' . $legal['id'] . ')'); ?>', '<?php echo $legal['id']; ?>'));
                                <?php 
                                    endif;
                                endforeach; 
                                ?>
                            }
                        }
                        if (nameGroup) {
                            nameGroup.style.display = 'block';
                            if (nameInput) {
                                nameInput.disabled = false;
                                nameInput.value = '';
                                nameInput.placeholder = 'Наименование владельца';
                            }
                        }
                    } else {
                        if (idGroup) idGroup.style.display = 'none';
                        if (nameGroup) {
                            nameGroup.style.display = 'block';
                            if (nameInput) {
                                nameInput.disabled = false;
                                nameInput.placeholder = 'Наименование владельца';
                            }
                        }
                    }
                    
                    // Обработчик изменения выбранного ID
                    if (idSelect && (type === 'citizen' || type === 'legal')) {
                        idSelect.onchange = function() {
                            const selectedOption = idSelect.options[idSelect.selectedIndex];
                            if (selectedOption && selectedOption.value && nameInput) {
                                const text = selectedOption.textContent;
                                const match = text.match(/^(.*?)\s*\(/);
                                if (match) {
                                    nameInput.value = match[1];
                                }
                            }
                        };
                    }
                    
                    updateTotal();
                }
                
                // Подсчет суммы долей
                function updateTotal() {
                    const percentInputs = document.querySelectorAll('input[name="share_percent[]"]');
                    let total = 0;
                    percentInputs.forEach(input => {
                        const val = parseFloat(input.value);
                        if (!isNaN(val)) {
                            total += val;
                        }
                    });
                    total = Math.round(total * 100) / 100;
                    
                    const warningDiv = document.getElementById('shareTotalWarning');
                    if (Math.abs(total - 100) < 0.01) {
                        warningDiv.className = 'share-summary valid';
                        warningDiv.innerHTML = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg> Сумма долей: ' + total + '% (корректно)';
                    } else {
                        warningDiv.className = 'share-summary invalid';
                        warningDiv.innerHTML = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 4.6 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 4.6a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg> Сумма долей: ' + total + '% (должно быть 100%)';
                    }
                }
                
                // Инициализация при загрузке
                document.addEventListener('DOMContentLoaded', function() {
                    // Настройка всех существующих полей
                    const typeSelects = document.querySelectorAll('select[name="share_type[]"]');
                    typeSelects.forEach(select => {
                        toggleShareIdField(select);
                    });
                    
                    // Добавляем обработчики на поля процентов
                    const percentInputs = document.querySelectorAll('input[name="share_percent[]"]');
                    percentInputs.forEach(input => {
                        input.addEventListener('change', updateTotal);
                        input.addEventListener('keyup', updateTotal);
                    });
                    
                    updateTotal();
                });
            </script>
            <?php else: ?>
                <div class="alert alert-error">Юридическое лицо не найдено</div>
            <?php endif; ?>

        <?php elseif ($action === 'register'): ?>
            <div class="form-container">
                <div class="form-title">Регистрация нового юридического лица</div>
                <form method="post" enctype="multipart/form-data" onsubmit="return validateForm()">
                    <input type="hidden" name="action" value="register">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Название организации *</label>
                            <input type="text" name="name" class="form-control" required maxlength="200">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Название латиницей *</label>
                            <input type="text" name="name_latin" class="form-control" required maxlength="200" title="Только латинские буквы (включая диакритические знаки: á, é, í, ó, ú, ü, ñ, ç и др.), цифры, пробелы, дефисы и точки">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Тип организации *</label>
                            <select name="type" class="form-control" required>
                                <option value="">Выберите тип</option>
                                <option value="people">Народное предприятие</option>
                                <option value="estate">Народное имение</option>
                                <option value="trade">Торговая организация</option>
                                <option value="state">Предприятие с государственным участием</option>
                                <option value="private">Частное предприятие</option>
                                <option value="foreign">Предприятие с иностранным капиталом</option>
                                <option value="family">Семейное предприятие</option>
                                <option value="small">Малое предприятие</option>
                                <option value="foreign_manage">Предприятие с иностранным управлением</option>
                                <option value="political_party">Политическая партия</option>
                                <option value="social_movement">Общественное движение</option>
                                <option value="trade_union">Профсоюз</option>
                                <option value="union_people">Объединение народных предприятий</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Капитал *</label>
                            <input type="text" name="capital" class="form-control" required placeholder="Например: 10 000 000 сум">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Тип владельца *</label>
                            <select name="owner_type" class="form-control" required id="ownerType" onchange="toggleOwnerSection()">
                                <option value="">Выберите тип владельца</option>
                                <option value="state">Государство</option>
                                <option value="regional_government">Правительство региона</option>
                                <option value="legal">Юридическое лицо</option>
                                <option value="citizen">Гражданин</option>
                            </select>
                        </div>
                        
                        <!-- Секция для государства (автоматически заполняется) -->
                        <div id="stateSection" class="owner-section full-width">
                            <div class="owner-info">
                                <h4 style="margin-bottom: 8px; color: #0d47a1;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Владелец: Государство</h4>
                                <p style="color: #1e293b; font-size: 15px;"><strong>Совет министров Королевства Нэц</strong></p>
                                <p style="color: #64748b; font-size: 13px;">Это значение устанавливается автоматически и не может быть изменено</p>
                                <input type="hidden" name="state_owner" value="Совет министров Королевства Нэц">
                            </div>
                        </div>
                        
                        <!-- Секция для правительства региона -->
                        <div id="regionalGovernmentSection" class="owner-section full-width">
                            <div class="form-group">
                                <label class="form-label">Название правительства региона *</label>
                                <input type="text" name="regional_government_name" class="form-control" placeholder="Например: Правительство Москвы, Правительство Санкт-Петербурга">
                                <small style="color: #64748b; font-size: 12px;">Укажите полное название правительства региона</small>
                            </div>
                        </div>
                        
                        <!-- Секция для выбора гражданина из CRS -->
                        <div id="citizenSection" class="owner-section full-width">
                            <div class="form-group">
                                <label class="form-label">Выберите гражданина из системы</label>
                                <select name="citizen_id" class="form-control" id="citizenSelect">
                                    <option value="">-- Выберите гражданина --</option>
                                    <?php foreach ($citizens as $citizen): ?>
                                        <option value="<?php echo $citizen['id']; ?>">
                                            <?php echo $citizen['name'] . ' ' . $citizen['surname'] . ' (ID: ' . $citizen['id'] . ', ' . $citizen['residence'] . ')'; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (empty($citizens)): ?>
                                    <p style="color: #dc2626; font-size: 13px; margin-top: 5px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 4.6 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 4.6a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg> В системе нет зарегистрированных граждан</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Секция для выбора юридического лица из системы -->
                        <div id="legalSection" class="owner-section full-width">
                            <div class="form-group">
                                <label class="form-label">Выберите юридическое лицо из системы</label>
                                <select name="legal_entity_id" class="form-control" id="legalSelect">
                                    <option value="">-- Выберите юрлицо --</option>
                                    <?php foreach ($legal_entities_ref as $legal): ?>
                                        <option value="<?php echo $legal['id']; ?>">
                                            <?php echo $legal['name'] . ' (ID: ' . $legal['id'] . ', ' . ($typeLabels[$legal['type']] ?? $legal['type']) . ')'; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (empty($legal_entities_ref)): ?>
                                    <p style="color: #dc2626; font-size: 13px; margin-top: 5px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 4.6 2.5 18a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 4.6a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg> В системе нет зарегистрированных юридических лиц</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label">Логотип организации</label>
                            <input type="file" name="logo" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml">
                            <small style="color: #64748b; font-size: 12px;">Рекомендуемый размер: до 2 МБ. Поддерживаются JPEG, PNG, GIF, WEBP, SVG</small>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label">Деятельность / Продукт *</label>
                            <input type="text" name="activity" class="form-control" required placeholder="Основные виды деятельности через запятую">
                            <small style="color: #64748b; font-size: 12px;">Например: Политическая деятельность, Социальные проекты, Защита прав работников, Производство мебели</small>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label">Адрес главного офиса *</label>
                            <textarea name="address" class="form-control" required rows="3" placeholder="Полный юридический адрес"></textarea>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-submit" style="margin-top: 20px;">Зарегистрировать юридическое лицо</button>
                </form>
            </div>

        <?php elseif ($action === 'edit' && isset($_GET['id'])): ?>
            <?php $entity = getLegalEntity($_GET['id']); ?>
            <?php if ($entity): ?>
            <div class="form-container">
                <div class="form-title">Редактирование: <?php echo html_entity_decode($entity['name']); ?></div>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?php echo $entity['id']; ?>">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Название организации</label>
                            <input type="text" name="name" class="form-control" value="<?php echo html_entity_decode($entity['name']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Название латиницей</label>
                            <input type="text" name="name_latin" class="form-control" value="<?php echo htmlspecialchars($entity['name_latin']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Тип организации</label>
                            <select name="type" class="form-control" required>
                                <option value="people" <?php echo $entity['type'] == 'people' ? 'selected' : ''; ?>>Народное предприятие</option>
                                <option value="estate" <?php echo $entity['type'] == 'estate' ? 'selected' : ''; ?>>Народное имение</option>
                                <option value="trade" <?php echo $entity['type'] == 'trade' ? 'selected' : ''; ?>>Торговая организация</option>
                                <option value="state" <?php echo $entity['type'] == 'state' ? 'selected' : ''; ?>>Предприятие с гос. участием</option>
                                <option value="private" <?php echo $entity['type'] == 'private' ? 'selected' : ''; ?>>Частное предприятие</option>
                                <option value="foreign" <?php echo $entity['type'] == 'foreign' ? 'selected' : ''; ?>>С иностранным капиталом</option>
                                <option value="family" <?php echo $entity['type'] == 'family' ? 'selected' : ''; ?>>Семейное предприятие</option>
                                <option value="small" <?php echo $entity['type'] == 'small' ? 'selected' : ''; ?>>Малое предприятие</option>
                                <option value="foreign_manage" <?php echo $entity['type'] == 'foreign_manage' ? 'selected' : ''; ?>>С иностранным управлением</option>
                                <option value="political_party" <?php echo $entity['type'] == 'political_party' ? 'selected' : ''; ?>>Политическая партия</option>
                                <option value="social_movement" <?php echo $entity['type'] == 'social_movement' ? 'selected' : ''; ?>>Общественное движение</option>
                                <option value="trade_union" <?php echo $entity['type'] == 'trade_union' ? 'selected' : ''; ?>>Профсоюз</option>
                                <option value="union_people" <?php echo $entity['type'] == 'union_people' ? 'selected' : ''; ?>>Объединение народных предприятий</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Капитал</label>
                            <input type="text" name="capital" class="form-control" value="<?php echo htmlspecialchars($entity['capital']); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Тип владельца</label>
                            <select name="owner_type" class="form-control" required id="editOwnerType" onchange="toggleEditOwnerSection()">
                                <option value="state" <?php echo $entity['owner_type'] == 'state' ? 'selected' : ''; ?>>Государство</option>
                                <option value="regional_government" <?php echo $entity['owner_type'] == 'regional_government' ? 'selected' : ''; ?>>Правительство региона</option>
                                <option value="legal" <?php echo $entity['owner_type'] == 'legal' ? 'selected' : ''; ?>>Юридическое лицо</option>
                                <option value="citizen" <?php echo $entity['owner_type'] == 'citizen' ? 'selected' : ''; ?>>Гражданин</option>
                            </select>
                        </div>
                        
                        <!-- Секция для государства (автоматически заполняется) -->
                        <div id="editStateSection" class="owner-section full-width <?php echo $entity['owner_type'] == 'state' ? 'active' : ''; ?>">
                            <div class="owner-info">
                                <h4 style="margin-bottom: 8px; color: #0d47a1;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg> Владелец: Государство</h4>
                                <p style="color: #1e293b; font-size: 15px;"><strong>Совет министров Королевства Нэц</strong></p>
                                <input type="hidden" name="state_owner" value="Совет министров Королевства Нэц">
                            </div>
                        </div>
                        
                        <!-- Секция для правительства региона -->
                        <div id="editRegionalGovernmentSection" class="owner-section full-width <?php echo $entity['owner_type'] == 'regional_government' ? 'active' : ''; ?>">
                            <div class="form-group">
                                <label class="form-label">Название правительства региона *</label>
                                <input type="text" name="regional_government_name" class="form-control" value="<?php echo htmlspecialchars($entity['owner_name'] ?? ''); ?>" placeholder="Например: Правительство Москвы, Правительство Санкт-Петербурга">
                                <small style="color: #64748b; font-size: 12px;">Укажите полное название правительства региона</small>
                            </div>
                        </div>
                        
                        <!-- Секция для выбора гражданина из CRS -->
                        <div id="editCitizenSection" class="owner-section full-width <?php echo $entity['owner_type'] == 'citizen' ? 'active' : ''; ?>">
                            <div class="form-group">
                                <label class="form-label">Выберите гражданина из системы</label>
                                <select name="citizen_id" class="form-control">
                                    <option value="">-- Выберите гражданина --</option>
                                    <?php foreach ($citizens as $citizen): ?>
                                        <option value="<?php echo $citizen['id']; ?>" 
                                            <?php echo (isset($entity['owner_id']) && $entity['owner_id'] == $citizen['id']) ? 'selected' : ''; ?>>
                                            <?php echo $citizen['name'] . ' ' . $citizen['surname'] . ' (ID: ' . $citizen['id'] . ')'; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if (isset($entity['owner_id']) && $entity['owner_id'] != 'GOV'): ?>
                                <p style="color: #64748b; font-size: 12px; margin-top: 5px;">Текущий владелец: <?php echo getOwnerDisplayName($entity); ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Секция для выбора юридического лица из системы -->
                        <div id="editLegalSection" class="owner-section full-width <?php echo $entity['owner_type'] == 'legal' ? 'active' : ''; ?>">
                            <div class="form-group">
                                <label class="form-label">Выберите юридическое лицо из системы</label>
                                <select name="legal_entity_id" class="form-control">
                                    <option value="">-- Выберите юрлицо --</option>
                                    <?php foreach ($legal_entities_ref as $legal): ?>
                                        <option value="<?php echo $legal['id']; ?>"
                                            <?php echo (isset($entity['owner_id']) && $entity['owner_id'] == $legal['id']) ? 'selected' : ''; ?>>
                                            <?php echo $legal['name'] . ' (ID: ' . $legal['id'] . ')'; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if (isset($entity['owner_id']) && $entity['owner_id'] != 'GOV'): ?>
                                <p style="color: #64748b; font-size: 12px; margin-top: 5px;">Текущий владелец: <?php echo getOwnerDisplayName($entity); ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Статус</label>
                            <select name="status" class="form-control">
                                <option value="active" <?php echo (!isset($entity['status']) || $entity['status'] == 'active') ? 'selected' : ''; ?>>Активно</option>
                                <option value="inactive" <?php echo (isset($entity['status']) && $entity['status'] == 'inactive') ? 'selected' : ''; ?>>Неактивно</option>
                            </select>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label">Текущий логотип</label>
                            <div class="logo-preview">
                                <div class="current-logo">
                                    <?php echo renderLogo($entity, 'medium'); ?>
                                    <span style="font-size: 14px; color: #64748b;">
                                        <?php if (getLogoPath($entity)): ?>
                                            Логотип загружен
                                        <?php else: ?>
                                            Логотип не загружен
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <?php if (getLogoPath($entity)): ?>
                                <div class="logo-actions">
                                    <button type="button" onclick="confirmDeleteLogo('<?php echo $entity['id']; ?>')" class="btn btn-outline btn-sm" style="color: #dc2626; border-color: #dc2626;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg> Удалить логотип</button>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label">Изменить логотип</label>
                            <input type="file" name="logo" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml">
                            <small style="color: #64748b; font-size: 12px;">Рекомендуемый размер: до 2 МБ. Поддерживаются JPEG, PNG, GIF, WEBP, SVG. Новый логотип заменит старый.</small>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label">Деятельность / Продукт</label>
                            <input type="text" name="activity" class="form-control" value="<?php echo htmlspecialchars($entity['activity']); ?>" required>
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="form-label">Адрес главного офиса</label>
                            <textarea name="address" class="form-control" required rows="3"><?php echo htmlspecialchars($entity['address']); ?></textarea>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 12px; margin-top: 20px;">
                        <button type="submit" class="btn-submit" style="flex: 1;">Сохранить изменения</button>
                        <a href="?action=list" class="btn btn-outline" style="flex: 0.3; text-align: center;">Отмена</a>
                    </div>
                </form>
            </div>
            
            <!-- Форма для удаления логотипа (скрытая) -->
            <form id="deleteLogoForm" method="post" style="display: none;">
                <input type="hidden" name="action" value="delete_logo">
                <input type="hidden" name="entity_id" id="deleteLogoEntityId">
            </form>
            
            <script>
                function confirmDeleteLogo(entityId) {
                    if (confirm('Вы уверены, что хотите удалить логотип? Это действие нельзя отменить.')) {
                        document.getElementById('deleteLogoEntityId').value = entityId;
                        document.getElementById('deleteLogoForm').submit();
                    }
                }
            </script>
            <?php else: ?>
                <div class="alert alert-error">Юридическое лицо не найдено</div>
            <?php endif; ?>

        <?php elseif ($action === 'search'): ?>
            <div class="form-container">
                <div class="form-title">Поиск юридических лиц</div>
                <form method="get">
                    <input type="hidden" name="action" value="search">
                    <div class="form-group">
                        <label class="form-label">Поиск по названию, ID или владельцу</label>
                        <input type="text" name="q" class="form-control" value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>" placeholder="Введите текст для поиска...">
                    </div>
                    <button type="submit" class="btn-submit">Найти</button>
                </form>
            </div>

            <?php if (isset($_GET['q']) && !empty($_GET['q'])): ?>
                <?php $results = searchLegalEntities($_GET['q']); ?>
                <div style="margin-top: 24px;">
                    <h3 style="margin-bottom: 16px;">Результаты поиска (<?php echo count($results); ?>)</h3>
                    <?php if (empty($results)): ?>
                        <div class="alert alert-error">Ничего не найдено</div>
                    <?php else: ?>
                        <div class="entity-grid">
                            <?php foreach ($results as $entity): ?>
                                <div class="entity-card">
                                    <div class="card-header">
                                        <div class="entity-icon">
                                            <?php echo renderLogo($entity, 'medium'); ?>
                                        </div>
                                        <div class="entity-main">
                                            <h3><?php echo html_entity_decode($entity['name']); ?></h3>
                                            <span class="entity-id">ID: <?php echo $entity['id']; ?></span>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="info-row">
                                            <span class="info-label">Тип</span>
                                            <span class="info-value">
                                                <?php echo isset($typeLabels[$entity['type']]) ? $typeLabels[$entity['type']] : $entity['type']; ?>
                                            </span>
                                        </div>
                                        <div class="info-row">
                                            <span class="info-label">Владелец</span>
                                            <span class="info-value">
                                                <span class="owner-badge <?php echo $entity['owner_type']; ?>">
                                                    <?php echo $ownerTypeLabels[$entity['owner_type']] ?? $entity['owner_type']; ?>
                                                </span>
                                            </span>
                                        </div>
                                        <div class="info-row">
                                            <span class="info-label">Наименование</span>
                                            <span class="info-value"><?php echo htmlspecialchars(getOwnerDisplayName($entity)); ?></span>
                                        </div>
                                    </div>
                                    <div class="card-footer">
                                        <div class="entity-status">
                                            <span class="status-dot"></span>
                                            <span>Активно</span>
                                        </div>
                                        <a href="?action=view&id=<?php echo $entity['id']; ?>" class="btn btn-outline btn-sm">Просмотр</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="footer">
            <p>© 2025 Citizen Registration System · Модуль управления юридическими лицами</p>
            <p style="margin-top: 8px; font-size: 12px;">Все данные хранятся в папке "legal_entities"</p>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <h3 class="modal-title">Подтверждение удаления</h3>
            <p>Вы уверены, что хотите удалить юридическое лицо <span id="deleteEntityName"></span>?</p>
            <p style="color: #dc2626; font-size: 14px; margin-top: 8px;">Это действие нельзя отменить. Логотип также будет удален.</p>
            <form method="post" id="deleteForm">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="deleteEntityId">
                <div class="modal-actions">
                    <button type="button" onclick="hideDeleteModal()" class="btn btn-outline" style="flex: 1;">Отмена</button>
                    <button type="submit" class="btn btn-primary" style="flex: 1; background: #dc2626;">Удалить</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showDeleteModal(id, name) {
            document.getElementById('deleteEntityId').value = id;
            document.getElementById('deleteEntityName').textContent = name;
            document.getElementById('deleteModal').classList.add('active');
        }

        function hideDeleteModal() {
            document.getElementById('deleteModal').classList.remove('active');
        }

        function toggleOwnerSection() {
            var ownerType = document.getElementById('ownerType').value;
            
            document.getElementById('stateSection').classList.remove('active');
            document.getElementById('regionalGovernmentSection').classList.remove('active');
            document.getElementById('citizenSection').classList.remove('active');
            document.getElementById('legalSection').classList.remove('active');
            
            if (ownerType === 'state') {
                document.getElementById('stateSection').classList.add('active');
                document.getElementById('citizenSelect').value = '';
                document.getElementById('legalSelect').value = '';
            } else if (ownerType === 'regional_government') {
                document.getElementById('regionalGovernmentSection').classList.add('active');
            } else if (ownerType === 'citizen') {
                document.getElementById('citizenSection').classList.add('active');
            } else if (ownerType === 'legal') {
                document.getElementById('legalSection').classList.add('active');
            }
        }

        function toggleEditOwnerSection() {
            var ownerType = document.getElementById('editOwnerType').value;
            
            document.getElementById('editStateSection').classList.remove('active');
            document.getElementById('editRegionalGovernmentSection').classList.remove('active');
            document.getElementById('editCitizenSection').classList.remove('active');
            document.getElementById('editLegalSection').classList.remove('active');
            
            if (ownerType === 'state') {
                document.getElementById('editStateSection').classList.add('active');
            } else if (ownerType === 'regional_government') {
                document.getElementById('editRegionalGovernmentSection').classList.add('active');
            } else if (ownerType === 'citizen') {
                document.getElementById('editCitizenSection').classList.add('active');
            } else if (ownerType === 'legal') {
                document.getElementById('editLegalSection').classList.add('active');
            }
        }

        function validateForm() {
            var ownerType = document.getElementById('ownerType').value;
            
            if (!ownerType) {
                alert('Пожалуйста, выберите тип владельца');
                return false;
            }
            
            if (ownerType === 'regional_government') {
                var regionalGovName = document.querySelector('input[name="regional_government_name"]');
                if (!regionalGovName.value.trim()) {
                    alert('Пожалуйста, укажите название правительства региона');
                    return false;
                }
            }
            
            if (ownerType === 'citizen') {
                var citizenSelect = document.getElementById('citizenSelect');
                if (!citizenSelect.value) {
                    alert('Пожалуйста, выберите гражданина из списка');
                    return false;
                }
            }
            
            if (ownerType === 'legal') {
                var legalSelect = document.getElementById('legalSelect');
                if (!legalSelect.value) {
                    alert('Пожалуйста, выберите юридическое лицо из списка');
                    return false;
                }
            }
            
            return true;
        }

        // Закрытие модального окна по клику вне его
        window.onclick = function(event) {
            var modal = document.getElementById('deleteModal');
            if (event.target === modal) {
                hideDeleteModal();
            }
        }

        // Инициализация секций при загрузке страницы
        window.onload = function() {
            if (document.getElementById('ownerType')) {
                toggleOwnerSection();
            }
            if (document.getElementById('editOwnerType')) {
                toggleEditOwnerSection();
            }
        }
    </script>
</body>
</html>