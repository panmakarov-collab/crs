<?php
$directory = 'citizens';
$legalEntitiesDirectory = 'legal_entities';
$propertiesDirectory = 'properties';
$settlementsDirectory = 'settlements';
$marriagesDirectory = 'marriages';
$awardsDirectory = 'awards';
$awardsIconsDirectory = 'awards/icons';

// Создание директорий, если их нет
foreach ([$directory, $legalEntitiesDirectory, $propertiesDirectory, $settlementsDirectory, $marriagesDirectory, $awardsDirectory, $awardsIconsDirectory] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

// Очистка входных данных
function sanitizeInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// Форматирование номера телефона
function formatPhoneNumber($phone) {
    if (empty($phone)) {
        return '';
    }
    
    // Удаляем все нецифровые символы
    $digits = preg_replace('/[^0-9]/', '', $phone);
    
    if (empty($digits)) {
        return '';
    }
    
    // Формат: +37 (00) 000-00-0
    if (strlen($digits) >= 11) {
        $country = substr($digits, 0, 2);
        $area = substr($digits, 2, 2);
        $first = substr($digits, 4, 3);
        $second = substr($digits, 7, 2);
        $third = substr($digits, 9, 1);
        
        return "+$country ($area) $first-$second-$third";
    }
    
    // Частичное форматирование
    if (strlen($digits) >= 2) {
        $result = '+' . substr($digits, 0, 2);
        if (strlen($digits) >= 4) {
            $result .= ' (' . substr($digits, 2, 2);
            if (strlen($digits) >= 5) {
                $result .= ')';
            }
            if (strlen($digits) >= 7) {
                $result .= ' ' . substr($digits, 4, 3);
                if (strlen($digits) >= 9) {
                    $result .= '-' . substr($digits, 7, 2);
                    if (strlen($digits) >= 10) {
                        $result .= '-' . substr($digits, 9, 1);
                    }
                } else if (strlen($digits) > 7) {
                    $result .= '-' . substr($digits, 7);
                }
            } else if (strlen($digits) > 4) {
                $result .= ' ' . substr($digits, 4);
            }
        }
        return $result;
    }
    
    return '+' . $digits;
}

// Валидация номера телефона
function validatePhoneNumber($phone) {
    if (empty($phone)) {
        return true;
    }
    
    $digits = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($digits) === 11 && substr($digits, 0, 2) === '37') {
        return true;
    }
    
    return false;
}

// Генерация уникальных ID
function generateCitizenId() {
    global $directory;
    do {
        $id = str_pad(mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT);
    } while (file_exists("$directory/$id.json"));
    return $id;
}

function generateMarriageId() {
    global $marriagesDirectory;
    do {
        $id = 'M-' . date('Y') . '-' . str_pad(mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
    } while (file_exists("$marriagesDirectory/$id.json"));
    return $id;
}

function generateAwardId() {
    global $awardsDirectory;
    do {
        $id = 'AWARD-' . date('Y') . '-' . str_pad(mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
    } while (file_exists("$awardsDirectory/$id.json"));
    return $id;
}

// Регистрация граждан
function registerCitizen($name, $surname, $birthdate, $birthplace, $nationality, $residence, $phone = '') {
    global $directory;
    $citizen_id = generateCitizenId();
    $data = [
        'id' => $citizen_id,
        'name' => $name,
        'surname' => $surname,
        'birthdate' => $birthdate,
        'birthplace' => $birthplace,
        'nationality' => $nationality,
        'residence' => $residence,
        'phone' => formatPhoneNumber($phone),
        'properties' => [],
        'organizations' => [],
        'vehicles' => [],
        'work_experience' => [],
        'marriages' => [],
        'current_marriage' => null,
        'awards' => []
    ];
    file_put_contents("$directory/$citizen_id.json", json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return $citizen_id;
}

// ========== ФУНКЦИИ ДЛЯ УПРАВЛЕНИЯ НАГРАДАМИ ==========

function createAward($name, $description, $type, $icon_file = null) {
    global $awardsDirectory, $awardsIconsDirectory;
    
    $award_id = generateAwardId();
    
    $icon_path = null;
    if ($icon_file && $icon_file['error'] === UPLOAD_ERR_OK) {
        $extension = pathinfo($icon_file['name'], PATHINFO_EXTENSION);
        $icon_filename = $award_id . '.' . $extension;
        $icon_path = $awardsIconsDirectory . '/' . $icon_filename;
        
        $allowed_types = ['image/png', 'image/jpeg', 'image/gif', 'image/svg+xml'];
        if (in_array($icon_file['type'], $allowed_types)) {
            move_uploaded_file($icon_file['tmp_name'], $icon_path);
        } else {
            return ['success' => false, 'message' => 'Недопустимый тип файла. Разрешены: PNG, JPG, GIF, SVG'];
        }
    }
    
    $award_data = [
        'id' => $award_id,
        'name' => $name,
        'description' => $description,
        'type' => $type,
        'icon' => $icon_path,
        'created_at' => date('Y-m-d H:i:s'),
        'total_awarded' => 0
    ];
    
    file_put_contents("$awardsDirectory/$award_id.json", json_encode($award_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return ['success' => true, 'message' => 'Награда успешно создана', 'award_id' => $award_id];
}

function editAward($award_id, $data, $icon_file = null) {
    global $awardsDirectory, $awardsIconsDirectory;
    
    $file = "$awardsDirectory/$award_id.json";
    if (!file_exists($file)) {
        return ['success' => false, 'message' => 'Награда не найдена'];
    }
    
    $award = json_decode(file_get_contents($file), true);
    
    foreach ($data as $key => $value) {
        if ($value !== '') {
            $award[$key] = $value;
        }
    }
    
    if ($icon_file && $icon_file['error'] === UPLOAD_ERR_OK) {
        if ($award['icon'] && file_exists($award['icon'])) {
            unlink($award['icon']);
        }
        
        $extension = pathinfo($icon_file['name'], PATHINFO_EXTENSION);
        $icon_filename = $award_id . '.' . $extension;
        $icon_path = $awardsIconsDirectory . '/' . $icon_filename;
        
        $allowed_types = ['image/png', 'image/jpeg', 'image/gif', 'image/svg+xml'];
        if (in_array($icon_file['type'], $allowed_types)) {
            move_uploaded_file($icon_file['tmp_name'], $icon_path);
            $award['icon'] = $icon_path;
        } else {
            return ['success' => false, 'message' => 'Недопустимый тип файла'];
        }
    }
    
    file_put_contents($file, json_encode($award, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    return ['success' => true, 'message' => 'Награда обновлена'];
}

function deleteAward($award_id) {
    global $awardsDirectory, $directory;
    
    $file = "$awardsDirectory/$award_id.json";
    if (!file_exists($file)) {
        return ['success' => false, 'message' => 'Награда не найдена'];
    }
    
    $award = json_decode(file_get_contents($file), true);
    
    if ($award['icon'] && file_exists($award['icon'])) {
        unlink($award['icon']);
    }
    
    $citizens = listAllCitizens();
    foreach ($citizens as $citizen) {
        if (isset($citizen['awards'])) {
            $updated = false;
            foreach ($citizen['awards'] as $key => $citizen_award) {
                if ($citizen_award['award_id'] === $award_id) {
                    unset($citizen['awards'][$key]);
                    $updated = true;
                }
            }
            if ($updated) {
                $citizen['awards'] = array_values($citizen['awards']);
                file_put_contents("$directory/{$citizen['id']}.json", json_encode($citizen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            }
        }
    }
    
    unlink($file);
    return ['success' => true, 'message' => 'Награда удалена'];
}

function getAllAwards() {
    global $awardsDirectory;
    $awards = [];
    
    if (!is_dir($awardsDirectory)) {
        return $awards;
    }
    
    foreach (glob("$awardsDirectory/*.json") as $file) {
        $award = json_decode(file_get_contents($file), true);
        $awards[] = $award;
    }
    
    usort($awards, function($a, $b) {
        return strcmp($a['name'], $b['name']);
    });
    
    return $awards;
}

function getAwardInfo($award_id) {
    global $awardsDirectory;
    $file = "$awardsDirectory/$award_id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

function awardCitizen($citizen_id, $award_id, $date, $reason, $document_number = null) {
    global $directory, $awardsDirectory;
    
    $citizen_file = "$directory/$citizen_id.json";
    $award_file = "$awardsDirectory/$award_id.json";
    
    if (!file_exists($citizen_file)) {
        return ['success' => false, 'message' => 'Гражданин не найден'];
    }
    
    if (!file_exists($award_file)) {
        return ['success' => false, 'message' => 'Награда не найдена'];
    }
    
    $citizen = json_decode(file_get_contents($citizen_file), true);
    $award = json_decode(file_get_contents($award_file), true);
    
    foreach ($citizen['awards'] ?? [] as $existing_award) {
        if ($existing_award['award_id'] === $award_id) {
            return ['success' => false, 'message' => 'Гражданин уже имеет эту награду'];
        }
    }
    
    $award_entry = [
        'award_id' => $award_id,
        'award_name' => $award['name'],
        'award_type' => $award['type'],
        'date' => $date,
        'reason' => $reason,
        'document_number' => $document_number ?? 'AWD-' . date('Y') . '-' . str_pad(mt_rand(0, 9999), 4, '0', STR_PAD_LEFT),
        'awarded_at' => date('Y-m-d H:i:s')
    ];
    
    if (!isset($citizen['awards'])) {
        $citizen['awards'] = [];
    }
    
    $citizen['awards'][] = $award_entry;
    
    usort($citizen['awards'], function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
    
    file_put_contents($citizen_file, json_encode($citizen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    
    $award['total_awarded']++;
    file_put_contents($award_file, json_encode($award, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    
    return ['success' => true, 'message' => 'Гражданин успешно награжден'];
}

function revokeAward($citizen_id, $award_id) {
    global $directory, $awardsDirectory;
    
    $citizen_file = "$directory/$citizen_id.json";
    
    if (!file_exists($citizen_file)) {
        return ['success' => false, 'message' => 'Гражданин не найден'];
    }
    
    $citizen = json_decode(file_get_contents($citizen_file), true);
    $found = false;
    
    foreach ($citizen['awards'] ?? [] as $key => $award) {
        if ($award['award_id'] === $award_id) {
            unset($citizen['awards'][$key]);
            $found = true;
            break;
        }
    }
    
    if ($found) {
        $citizen['awards'] = array_values($citizen['awards']);
        file_put_contents($citizen_file, json_encode($citizen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        
        $award_file = "$awardsDirectory/$award_id.json";
        if (file_exists($award_file)) {
            $award = json_decode(file_get_contents($award_file), true);
            $award['total_awarded'] = max(0, $award['total_awarded'] - 1);
            file_put_contents($award_file, json_encode($award, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
        
        return ['success' => true, 'message' => 'Награда снята'];
    }
    
    return ['success' => false, 'message' => 'Награда не найдена у гражданина'];
}

function getCitizenAwards($citizen_id) {
    global $directory;
    
    $citizen_file = "$directory/$citizen_id.json";
    if (!file_exists($citizen_file)) {
        return [];
    }
    
    $citizen = json_decode(file_get_contents($citizen_file), true);
    $awards = $citizen['awards'] ?? [];
    
    foreach ($awards as &$award) {
        $award_info = getAwardInfo($award['award_id']);
        if ($award_info) {
            $award['icon'] = $award_info['icon'] ?? null;
            $award['description'] = $award_info['description'] ?? '';
        }
    }
    
    return $awards;
}

function getAwardsStats() {
    global $awardsDirectory, $directory;
    
    $stats = [
        'total_awards' => 0,
        'total_types' => 0,
        'by_type' => [],
        'most_awarded' => [],
        'recent_awards' => []
    ];
    
    if (!is_dir($awardsDirectory)) {
        return $stats;
    }
    
    $awards = getAllAwards();
    $stats['total_types'] = count($awards);
    
    $all_awards = [];
    foreach (glob("$directory/*.json") as $file) {
        $citizen = json_decode(file_get_contents($file), true);
        if (isset($citizen['awards'])) {
            foreach ($citizen['awards'] as $award) {
                $all_awards[] = $award;
                $stats['total_awards']++;
                
                $type = $award['award_type'] ?? 'other';
                if (!isset($stats['by_type'][$type])) {
                    $stats['by_type'][$type] = 0;
                }
                $stats['by_type'][$type]++;
            }
        }
    }
    
    $award_counts = [];
    foreach ($all_awards as $award) {
        $id = $award['award_id'];
        if (!isset($award_counts[$id])) {
            $award_counts[$id] = [
                'name' => $award['award_name'],
                'count' => 0
            ];
        }
        $award_counts[$id]['count']++;
    }
    
    usort($award_counts, function($a, $b) {
        return $b['count'] - $a['count'];
    });
    
    $stats['most_awarded'] = array_slice($award_counts, 0, 5);
    
    usort($all_awards, function($a, $b) {
        return strtotime($b['awarded_at']) - strtotime($a['awarded_at']);
    });
    
    $stats['recent_awards'] = array_slice($all_awards, 0, 5);
    
    return $stats;
}

// ========== ФУНКЦИИ ДЛЯ УПРАВЛЕНИЯ ТРУДОВЫМ СТАЖЕМ ==========

function addWorkExperience($citizen_id, $work_data) {
    global $directory;
    $file = "$directory/$citizen_id.json";
    if (file_exists($file)) {
        $citizen = json_decode(file_get_contents($file), true);
        
        $work_data['id'] = 'WORK-' . date('Y') . '-' . uniqid();
        $work_data['created_at'] = date('Y-m-d H:i:s');
        
        $citizen['work_experience'][] = $work_data;
        
        usort($citizen['work_experience'], function($a, $b) {
            return strtotime($b['start_date']) - strtotime($a['start_date']);
        });
        
        file_put_contents($file, json_encode($citizen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return ['success' => true, 'message' => 'Опыт работы успешно добавлен', 'work_id' => $work_data['id']];
    }
    return ['success' => false, 'message' => 'Гражданин не найден'];
}

function editWorkExperience($citizen_id, $work_id, $work_data) {
    global $directory;
    $file = "$directory/$citizen_id.json";
    if (file_exists($file)) {
        $citizen = json_decode(file_get_contents($file), true);
        $found = false;
        
        foreach ($citizen['work_experience'] as &$work) {
            if ($work['id'] === $work_id) {
                foreach ($work_data as $key => $value) {
                    if ($value !== '') {
                        $work[$key] = $value;
                    }
                }
                $work['updated_at'] = date('Y-m-d H:i:s');
                $found = true;
                break;
            }
        }
        
        if ($found) {
            file_put_contents($file, json_encode($citizen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return ['success' => true, 'message' => 'Запись обновлена'];
        }
        return ['success' => false, 'message' => 'Запись не найдена'];
    }
    return ['success' => false, 'message' => 'Гражданин не найден'];
}

function deleteWorkExperience($citizen_id, $work_id) {
    global $directory;
    $file = "$directory/$citizen_id.json";
    if (file_exists($file)) {
        $citizen = json_decode(file_get_contents($file), true);
        $original_count = count($citizen['work_experience']);
        
        $citizen['work_experience'] = array_filter($citizen['work_experience'], function($work) use ($work_id) {
            return $work['id'] !== $work_id;
        });
        
        if (count($citizen['work_experience']) < $original_count) {
            $citizen['work_experience'] = array_values($citizen['work_experience']);
            file_put_contents($file, json_encode($citizen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return ['success' => true, 'message' => 'Запись удалена'];
        }
        return ['success' => false, 'message' => 'Запись не найдена'];
    }
    return ['success' => false, 'message' => 'Гражданин не найден'];
}

function getWorkExperience($citizen_id) {
    global $directory;
    $file = "$directory/$citizen_id.json";
    if (file_exists($file)) {
        $citizen = json_decode(file_get_contents($file), true);
        return $citizen['work_experience'] ?? [];
    }
    return [];
}

function getWorkExperienceById($citizen_id, $work_id) {
    $works = getWorkExperience($citizen_id);
    foreach ($works as $work) {
        if ($work['id'] === $work_id) {
            return $work;
        }
    }
    return null;
}

function calculateTotalWorkExperience($citizen_id) {
    $works = getWorkExperience($citizen_id);
    $total_days = 0;
    $current_work = null;
    
    foreach ($works as $work) {
        $start = new DateTime($work['start_date']);
        $end = (!empty($work['end_date']) && $work['end_date'] !== '') 
            ? new DateTime($work['end_date']) 
            : new DateTime();
        
        $interval = $start->diff($end);
        $total_days += $interval->days;
        
        if (empty($work['end_date']) || $work['end_date'] === '') {
            $current_work = $work;
        }
    }
    
    $years = floor($total_days / 365);
    $months = floor(($total_days % 365) / 30);
    $days = ($total_days % 365) % 30;
    
    return [
        'total_days' => $total_days,
        'years' => $years,
        'months' => $months,
        'days' => $days,
        'current_work' => $current_work,
        'jobs_count' => count($works)
    ];
}

function getWorkStatistics() {
    global $directory;
    $stats = [
        'total_jobs' => 0,
        'citizens_with_work' => 0,
        'average_jobs_per_citizen' => 0,
        'total_citizens' => 0
    ];
    
    $citizens = listAllCitizens();
    $stats['total_citizens'] = count($citizens);
    
    $jobs_sum = 0;
    foreach ($citizens as $citizen) {
        $jobs_count = count($citizen['work_experience'] ?? []);
        $jobs_sum += $jobs_count;
        if ($jobs_count > 0) {
            $stats['citizens_with_work']++;
        }
    }
    
    $stats['total_jobs'] = $jobs_sum;
    $stats['average_jobs_per_citizen'] = $stats['total_citizens'] > 0 
        ? round($jobs_sum / $stats['total_citizens'], 1) 
        : 0;
    
    return $stats;
}

// ========== ФУНКЦИИ ДЛЯ УПРАВЛЕНИЯ ГРАЖДАНАМИ ==========

function editCitizen($id, $data) {
    global $directory;
    $file = "$directory/$id.json";
    if (file_exists($file)) {
        $citizen = json_decode(file_get_contents($file), true);
        
        if (isset($data['phone'])) {
            $data['phone'] = formatPhoneNumber($data['phone']);
        }
        
        $citizen = array_merge($citizen, array_filter($data, function($value) { return $value !== ''; }));
        file_put_contents($file, json_encode($citizen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return true;
    }
    return false;
}

function viewCitizen($citizen_id) {
    global $directory;
    $file = "$directory/$citizen_id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

function listAllCitizens() {
    global $directory;
    $citizens = [];
    foreach (glob("$directory/*.json") as $file) {
        $citizen = json_decode(file_get_contents($file), true);
        $citizens[] = $citizen;
    }
    usort($citizens, function($a, $b) {
        return $a['id'] <=> $b['id'];
    });
    return $citizens;
}

function searchCitizen($name, $surname) {
    global $directory;
    $citizens = [];
    foreach (glob("$directory/*.json") as $file) {
        $citizen = json_decode(file_get_contents($file), true);
        if (($name === '' || stripos($citizen['name'], $name) !== false) &&
            ($surname === '' || stripos($citizen['surname'], $surname) !== false)) {
            $citizens[] = $citizen;
        }
    }
    return $citizens;
}

function deleteCitizen($id) {
    global $directory;
    $filePath = $directory . '/' . $id . '.json';
    if (file_exists($filePath)) {
        unlink($filePath);
        return true;
    }
    return false;
}

// ========== ФУНКЦИИ ДЛЯ РЕГИСТРАЦИИ БРАКОВ ==========

function registerMarriage($citizen1_id, $citizen2_id, $marriage_date, $marriage_place, $marriage_type = 'civil') {
    global $directory, $marriagesDirectory;
    
    $citizen1 = viewCitizen($citizen1_id);
    $citizen2 = viewCitizen($citizen2_id);
    
    if (!$citizen1 || !$citizen2) {
        return ['success' => false, 'message' => 'Один из граждан не найден'];
    }
    
    if (!empty($citizen1['current_marriage'])) {
        return ['success' => false, 'message' => 'Первый гражданин уже состоит в браке'];
    }
    if (!empty($citizen2['current_marriage'])) {
        return ['success' => false, 'message' => 'Второй гражданин уже состоит в браке'];
    }
    
    $marriage_id = generateMarriageId();
    
    $marriage_data = [
        'id' => $marriage_id,
        'citizen1_id' => $citizen1_id,
        'citizen2_id' => $citizen2_id,
        'citizen1_name' => $citizen1['name'] . ' ' . $citizen1['surname'],
        'citizen2_name' => $citizen2['name'] . ' ' . $citizen2['surname'],
        'marriage_date' => $marriage_date,
        'marriage_place' => $marriage_place,
        'marriage_type' => $marriage_type,
        'status' => 'active',
        'divorce_date' => null,
        'divorce_reason' => null,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
        'children' => [],
        'property_share' => 'community',
        'marriage_certificate' => 'MCRT-' . date('Y') . '-' . str_pad(mt_rand(0, 99999), 5, '0', STR_PAD_LEFT)
    ];
    
    file_put_contents("$marriagesDirectory/$marriage_id.json", json_encode($marriage_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    
    $citizen1['marriages'][] = $marriage_id;
    $citizen1['current_marriage'] = $marriage_id;
    $citizen1['spouse'] = [
        'id' => $citizen2_id,
        'name' => $citizen2['name'] . ' ' . $citizen2['surname'],
        'marriage_id' => $marriage_id,
        'marriage_date' => $marriage_date
    ];
    
    $citizen2['marriages'][] = $marriage_id;
    $citizen2['current_marriage'] = $marriage_id;
    $citizen2['spouse'] = [
        'id' => $citizen1_id,
        'name' => $citizen1['name'] . ' ' . $citizen1['surname'],
        'marriage_id' => $marriage_id,
        'marriage_date' => $marriage_date
    ];
    
    file_put_contents("$directory/$citizen1_id.json", json_encode($citizen1, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    file_put_contents("$directory/$citizen2_id.json", json_encode($citizen2, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    
    return ['success' => true, 'message' => 'Брак успешно зарегистрирован', 'marriage_id' => $marriage_id];
}

function registerDivorce($marriage_id, $divorce_date, $divorce_reason = '', $initiated_by = null) {
    global $directory, $marriagesDirectory;
    
    $marriage_file = "$marriagesDirectory/$marriage_id.json";
    if (!file_exists($marriage_file)) {
        return ['success' => false, 'message' => 'Брак не найден'];
    }
    
    $marriage = json_decode(file_get_contents($marriage_file), true);
    
    if ($marriage['status'] !== 'active') {
        return ['success' => false, 'message' => 'Этот брак уже не активен'];
    }
    
    $marriage['status'] = 'divorced';
    $marriage['divorce_date'] = $divorce_date;
    $marriage['divorce_reason'] = $divorce_reason;
    $marriage['updated_at'] = date('Y-m-d H:i:s');
    
    file_put_contents($marriage_file, json_encode($marriage, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    
    $citizen1 = viewCitizen($marriage['citizen1_id']);
    $citizen2 = viewCitizen($marriage['citizen2_id']);
    
    if ($citizen1) {
        unset($citizen1['spouse']);
        $citizen1['current_marriage'] = null;
        if (!isset($citizen1['previous_marriages'])) {
            $citizen1['previous_marriages'] = [];
        }
        $citizen1['previous_marriages'][] = [
            'marriage_id' => $marriage_id,
            'spouse' => $marriage['citizen2_name'],
            'marriage_date' => $marriage['marriage_date'],
            'divorce_date' => $divorce_date,
            'divorce_reason' => $divorce_reason
        ];
        file_put_contents("$directory/{$citizen1['id']}.json", json_encode($citizen1, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    
    if ($citizen2) {
        unset($citizen2['spouse']);
        $citizen2['current_marriage'] = null;
        if (!isset($citizen2['previous_marriages'])) {
            $citizen2['previous_marriages'] = [];
        }
        $citizen2['previous_marriages'][] = [
            'marriage_id' => $marriage_id,
            'spouse' => $marriage['citizen1_name'],
            'marriage_date' => $marriage['marriage_date'],
            'divorce_date' => $divorce_date,
            'divorce_reason' => $divorce_reason
        ];
        file_put_contents("$directory/{$citizen2['id']}.json", json_encode($citizen2, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    
    return ['success' => true, 'message' => 'Развод зарегистрирован'];
}

function getMarriageInfo($marriage_id) {
    global $marriagesDirectory;
    $file = "$marriagesDirectory/$marriage_id.json";
    if (file_exists($file)) {
        return json_decode(file_get_contents($file), true);
    }
    return null;
}

function getCitizenMarriages($citizen_id) {
    global $marriagesDirectory;
    $marriages = [];
    
    if (!is_dir($marriagesDirectory)) {
        return $marriages;
    }
    
    foreach (glob("$marriagesDirectory/*.json") as $file) {
        $marriage = json_decode(file_get_contents($file), true);
        if (($marriage['citizen1_id'] === $citizen_id || $marriage['citizen2_id'] === $citizen_id)) {
            $marriages[] = $marriage;
        }
    }
    
    usort($marriages, function($a, $b) {
        return strtotime($b['marriage_date']) - strtotime($a['marriage_date']);
    });
    
    return $marriages;
}

function getCitizenActiveMarriage($citizen_id) {
    $citizen = viewCitizen($citizen_id);
    if ($citizen && !empty($citizen['current_marriage'])) {
        return getMarriageInfo($citizen['current_marriage']);
    }
    return null;
}

function areMarried($citizen1_id, $citizen2_id) {
    $marriage = getCitizenActiveMarriage($citizen1_id);
    if ($marriage) {
        return ($marriage['citizen1_id'] === $citizen2_id || $marriage['citizen2_id'] === $citizen2_id);
    }
    return false;
}

function getMarriageStats() {
    global $marriagesDirectory;
    
    $stats = [
        'total' => 0,
        'active' => 0,
        'divorced' => 0,
        'by_year' => [],
        'by_type' => []
    ];
    
    if (!is_dir($marriagesDirectory)) {
        return $stats;
    }
    
    foreach (glob("$marriagesDirectory/*.json") as $file) {
        $marriage = json_decode(file_get_contents($file), true);
        $stats['total']++;
        
        if ($marriage['status'] === 'active') {
            $stats['active']++;
        } else {
            $stats['divorced']++;
        }
        
        $year = date('Y', strtotime($marriage['marriage_date']));
        if (!isset($stats['by_year'][$year])) {
            $stats['by_year'][$year] = 0;
        }
        $stats['by_year'][$year]++;
        
        $type = $marriage['marriage_type'];
        if (!isset($stats['by_type'][$type])) {
            $stats['by_type'][$type] = 0;
        }
        $stats['by_type'][$type]++;
    }
    
    return $stats;
}

// ========== ФУНКЦИИ ДЛЯ ПОЛУЧЕНИЯ СВЯЗАННЫХ ДАННЫХ ==========

function getLegalEntitiesByCitizen($citizen_id) {
    global $legalEntitiesDirectory;
    $entities = [];
    
    if (!is_dir($legalEntitiesDirectory)) {
        return $entities;
    }
    
    foreach (glob("$legalEntitiesDirectory/*.json") as $file) {
        $entity = json_decode(file_get_contents($file), true);
        if (isset($entity['owner_type']) && $entity['owner_type'] === 'citizen' && 
            isset($entity['owner_id']) && $entity['owner_id'] === $citizen_id) {
            $entities[] = $entity;
        }
    }
    
    return $entities;
}

function getPropertiesByCitizen($citizen_id) {
    global $propertiesDirectory;
    $properties = [];
    
    if (!is_dir($propertiesDirectory)) {
        return $properties;
    }
    
    foreach (glob("$propertiesDirectory/*.json") as $file) {
        $property = json_decode(file_get_contents($file), true);
        if (isset($property['owner_type']) && $property['owner_type'] === 'citizen' && 
            isset($property['owner_id']) && $property['owner_id'] === $citizen_id) {
            $properties[] = $property;
        }
    }
    
    return $properties;
}

function getSettlementsByCitizen($citizen) {
    global $settlementsDirectory;
    $settlements = [];
    
    if (!is_dir($settlementsDirectory) || empty($citizen['residence'])) {
        return $settlements;
    }
    
    foreach (glob("$settlementsDirectory/*.json") as $file) {
        $settlement = json_decode(file_get_contents($file), true);
        if (stripos($settlement['name'], $citizen['residence']) !== false) {
            $settlements[] = $settlement;
        }
    }
    
    return $settlements;
}

function getRentedHousingByCitizen($citizen_id) {
    $housing = [];
    $housingFile = 'assigned_housing.json';
    
    if (file_exists($housingFile)) {
        $assigned = json_decode(file_get_contents($housingFile), true);
        if (is_array($assigned)) {
            foreach ($assigned as $entry) {
                if (isset($entry['citizen_id']) && $entry['citizen_id'] === $citizen_id) {
                    $housing[] = $entry;
                }
            }
        }
    }
    
    return $housing;
}

function getCitizenFullStats($citizen_id) {
    $citizen = viewCitizen($citizen_id);
    if (!$citizen) {
        return null;
    }
    
    $active_marriage = getCitizenActiveMarriage($citizen_id);
    $all_marriages = getCitizenMarriages($citizen_id);
    $work_stats = calculateTotalWorkExperience($citizen_id);
    $awards = getCitizenAwards($citizen_id);
    
    $stats = [
        'citizen' => $citizen,
        'work_experience' => $citizen['work_experience'] ?? [],
        'work_experience_count' => count($citizen['work_experience'] ?? []),
        'work_stats' => $work_stats,
        'legal_entities' => getLegalEntitiesByCitizen($citizen_id),
        'properties' => getPropertiesByCitizen($citizen_id),
        'settlements' => getSettlementsByCitizen($citizen),
        'rented_housing' => getRentedHousingByCitizen($citizen_id),
        'total_properties_value' => 0,
        'total_legal_entities_capital' => 0,
        'marriages' => $all_marriages,
        'active_marriage' => $active_marriage,
        'marriage_count' => count($all_marriages),
        'awards' => $awards,
        'awards_count' => count($awards),
        'phone' => $citizen['phone'] ?? ''
    ];
    
    foreach ($stats['properties'] as $property) {
        $stats['total_properties_value'] += floatval($property['total_cost'] ?? 0);
    }
    
    foreach ($stats['legal_entities'] as $entity) {
        $capital = preg_replace('/[^0-9]/', '', $entity['capital'] ?? '0');
        $stats['total_legal_entities_capital'] += floatval($capital);
    }
    
    return $stats;
}

function getSystemStats() {
    global $directory, $legalEntitiesDirectory, $propertiesDirectory, $settlementsDirectory, $marriagesDirectory, $awardsDirectory;
    
    $stats = [
        'citizens' => count(glob("$directory/*.json")),
        'legal_entities' => count(glob("$legalEntitiesDirectory/*.json")),
        'properties' => count(glob("$propertiesDirectory/*.json")),
        'settlements' => count(glob("$settlementsDirectory/*.json")),
        'marriages' => count(glob("$marriagesDirectory/*.json")),
        'awards' => count(glob("$awardsDirectory/*.json"))
    ];
    
    return $stats;
}

// Обработка POST-запросов
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_GET['action'] ?? '';
    
    if ($action === 'register') {
        $name = sanitizeInput($_POST['name']);
        $surname = sanitizeInput($_POST['surname']);
        $birthdate = sanitizeInput($_POST['birthdate']);
        $birthplace = sanitizeInput($_POST['birthplace']);
        $nationality = sanitizeInput($_POST['nationality']);
        $residence = sanitizeInput($_POST['residence']);
        $phone = sanitizeInput($_POST['phone'] ?? '');
        
        if (!empty($phone) && !validatePhoneNumber($phone)) {
            $message = "Неверный формат номера телефона. Используйте формат: +37 (00) 000-00-0";
        } else {
            $citizen_id = registerCitizen($name, $surname, $birthdate, $birthplace, $nationality, $residence, $phone);
            $message = "Гражданин успешно зарегистрирован с ID: $citizen_id";
        }
        
    } elseif ($action === 'edit_citizen') {
        $id = sanitizeInput($_POST['id']);
        $data = [
            'name' => sanitizeInput($_POST['name'] ?? ''),
            'surname' => sanitizeInput($_POST['surname'] ?? ''),
            'birthdate' => sanitizeInput($_POST['birthdate'] ?? ''),
            'birthplace' => sanitizeInput($_POST['birthplace'] ?? ''),
            'nationality' => sanitizeInput($_POST['nationality'] ?? ''),
            'residence' => sanitizeInput($_POST['residence'] ?? ''),
            'phone' => sanitizeInput($_POST['phone'] ?? '')
        ];
        
        if (!empty($data['phone']) && !validatePhoneNumber($data['phone'])) {
            $message = "Неверный формат номера телефона. Используйте формат: +37 (00) 000-00-0";
        } elseif (editCitizen($id, $data)) {
            $message = "Данные гражданина с ID $id успешно обновлены.";
        } else {
            $message = "Гражданин с ID $id не найден.";
        }
        
    } elseif ($action === 'add_work_experience') {
        $citizen_id = sanitizeInput($_POST['citizen_id']);
        $work_data = [
            'workplace' => sanitizeInput($_POST['workplace']),
            'position' => sanitizeInput($_POST['position']),
            'start_date' => sanitizeInput($_POST['start_date']),
            'end_date' => sanitizeInput($_POST['end_date'] ?? ''),
            'description' => sanitizeInput($_POST['description'] ?? ''),
            'work_type' => sanitizeInput($_POST['work_type'] ?? 'full_time')
        ];
        $result = addWorkExperience($citizen_id, $work_data);
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'edit_work_experience') {
        $citizen_id = sanitizeInput($_POST['citizen_id']);
        $work_id = sanitizeInput($_POST['work_id']);
        $work_data = [
            'workplace' => sanitizeInput($_POST['workplace'] ?? ''),
            'position' => sanitizeInput($_POST['position'] ?? ''),
            'start_date' => sanitizeInput($_POST['start_date'] ?? ''),
            'end_date' => sanitizeInput($_POST['end_date'] ?? ''),
            'description' => sanitizeInput($_POST['description'] ?? ''),
            'work_type' => sanitizeInput($_POST['work_type'] ?? '')
        ];
        $result = editWorkExperience($citizen_id, $work_id, $work_data);
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'delete_work_experience') {
        $citizen_id = sanitizeInput($_POST['citizen_id']);
        $work_id = sanitizeInput($_POST['work_id']);
        $result = deleteWorkExperience($citizen_id, $work_id);
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'delete_citizen') {
        $id = sanitizeInput($_POST['citizen_id']);
        if (deleteCitizen($id)) {
            $message = "Гражданин с ID $id успешно удалён.";
        } else {
            $message = "Гражданин с ID $id не найден.";
        }
        
    } elseif ($action === 'register_marriage') {
        $citizen1_id = sanitizeInput($_POST['citizen1_id']);
        $citizen2_id = sanitizeInput($_POST['citizen2_id']);
        $marriage_date = sanitizeInput($_POST['marriage_date']);
        $marriage_place = sanitizeInput($_POST['marriage_place']);
        $marriage_type = sanitizeInput($_POST['marriage_type'] ?? 'civil');
        
        $result = registerMarriage($citizen1_id, $citizen2_id, $marriage_date, $marriage_place, $marriage_type);
        
        if ($result['success']) {
            $message = "" . $result['message'] . " (ID брака: {$result['marriage_id']})";
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'register_divorce') {
        $marriage_id = sanitizeInput($_POST['marriage_id']);
        $divorce_date = sanitizeInput($_POST['divorce_date']);
        $divorce_reason = sanitizeInput($_POST['divorce_reason'] ?? '');
        
        $result = registerDivorce($marriage_id, $divorce_date, $divorce_reason);
        
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'create_award') {
        $name = sanitizeInput($_POST['name']);
        $description = sanitizeInput($_POST['description']);
        $type = sanitizeInput($_POST['type']);
        $icon_file = $_FILES['icon'] ?? null;
        
        $result = createAward($name, $description, $type, $icon_file);
        
        if ($result['success']) {
            $message = "" . $result['message'] . " (ID: {$result['award_id']})";
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'edit_award') {
        $award_id = sanitizeInput($_POST['award_id']);
        $data = [
            'name' => sanitizeInput($_POST['name'] ?? ''),
            'description' => sanitizeInput($_POST['description'] ?? ''),
            'type' => sanitizeInput($_POST['type'] ?? '')
        ];
        $icon_file = $_FILES['icon'] ?? null;
        
        $result = editAward($award_id, $data, $icon_file);
        
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'delete_award') {
        $award_id = sanitizeInput($_POST['award_id']);
        $result = deleteAward($award_id);
        
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'award_citizen') {
        $citizen_id = sanitizeInput($_POST['citizen_id']);
        $award_id = sanitizeInput($_POST['award_id']);
        $date = sanitizeInput($_POST['date']);
        $reason = sanitizeInput($_POST['reason']);
        $document_number = sanitizeInput($_POST['document_number'] ?? null);
        
        $result = awardCitizen($citizen_id, $award_id, $date, $reason, $document_number);
        
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
        
    } elseif ($action === 'revoke_award') {
        $citizen_id = sanitizeInput($_POST['citizen_id']);
        $award_id = sanitizeInput($_POST['award_id']);
        
        $result = revokeAward($citizen_id, $award_id);
        
        if ($result['success']) {
            $message = "" . $result['message'];
        } else {
            $message = "" . $result['message'];
        }
    }
}

$action = $_GET['action'] ?? 'start';
$citizens = listAllCitizens();
$stats = getSystemStats();
$marriage_stats = getMarriageStats();
$work_stats = getWorkStatistics();
$awards = getAllAwards();
$awards_stats = getAwardsStats();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>CRS · Citizen Registration System</title>
    <link rel="shortcut icon" href="/images/icon.png" type="image/x-icon">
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
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .header {
            background: white;
            border-bottom: 1px solid #e9edf2;
            padding: 16px 0;
            position: sticky;
            top: 0;
            z-index: 100;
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

        .header-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .header-link {
            padding: 8px 16px;
            color: #1e293b;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            border-radius: 8px;
            transition: background 0.2s;
        }

        .header-link:hover {
            background: #f1f5f9;
        }

        .hero {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 24px;
            padding: 48px 56px;
            margin: 32px 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 32px;
            border: 1px solid #e9edf2;
        }

        .hero-content h1 {
            font-size: 40px;
            font-weight: 700;
            color: #0f2b4b;
            margin-bottom: 12px;
            line-height: 1.2;
        }

        .hero-content p {
            font-size: 18px;
            color: #475569;
            margin-bottom: 24px;
        }

        .hero-buttons {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 15px;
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

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-success:hover {
            background: #059669;
        }

        .btn-warning {
            background: #f59e0b;
            color: white;
        }

        .btn-warning:hover {
            background: #d97706;
        }

        .btn-info {
            background: #3b82f6;
            color: white;
        }

        .btn-info:hover {
            background: #2563eb;
        }

        .btn-romance {
            background: #e83e8c;
            color: white;
        }

        .btn-romance:hover {
            background: #d3317a;
        }

        .btn-work {
            background: #8b5cf6;
            color: white;
        }

        .btn-work:hover {
            background: #7c3aed;
        }

        .btn-award {
            background: #fbbf24;
            color: #1e293b;
        }

        .btn-award:hover {
            background: #f59e0b;
        }

        .hero-stats {
            background: white;
            padding: 24px 32px;
            border-radius: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.02);
            text-align: center;
        }

        .stats-number {
            font-size: 44px;
            font-weight: 700;
            color: #1a4d8c;
            line-height: 1;
        }

        .stats-label {
            font-size: 14px;
            color: #64748b;
            margin-top: 4px;
        }

        .section-title {
            font-size: 24px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 24px;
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

        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 48px;
        }

        .card {
            background: white;
            border-radius: 20px;
            padding: 24px;
            border: 1px solid #e9edf2;
            transition: all 0.2s;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px -8px rgba(26, 77, 140, 0.15);
            border-color: #1a4d8c;
        }

        .card-icon {
            width: 48px;
            height: 48px;
            background: #f0f4fa;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: #1a4d8c;
            margin-bottom: 8px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
        }

        .card-desc {
            font-size: 14px;
            color: #64748b;
            line-height: 1.5;
        }

        .form-container {
            background: white;
            border-radius: 24px;
            padding: 32px;
            border: 1px solid #e9edf2;
            margin: 24px 0;
        }

        .form-title {
            font-size: 24px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e9edf2;
        }

        .form-group {
            margin-bottom: 20px;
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

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23334155' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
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
            margin-top: 8px;
        }

        .btn-submit:hover {
            background: #0f3a6b;
        }

        .btn-romance-submit {
            background: #e83e8c;
            color: white;
            padding: 14px 28px;
            font-size: 16px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
            margin-top: 8px;
        }

        .btn-romance-submit:hover {
            background: #d3317a;
        }

        .btn-work-submit {
            background: #8b5cf6;
            color: white;
            padding: 14px 28px;
            font-size: 16px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
            margin-top: 8px;
        }

        .btn-work-submit:hover {
            background: #7c3aed;
        }

        .btn-award-submit {
            background: #fbbf24;
            color: #1e293b;
            padding: 14px 28px;
            font-size: 16px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
            margin-top: 8px;
        }

        .btn-award-submit:hover {
            background: #f59e0b;
        }

        .list-container {
            background: white;
            border-radius: 24px;
            border: 1px solid #e9edf2;
            overflow: hidden;
            margin: 24px 0;
        }

        .list-header {
            padding: 20px 24px;
            background: #f8fafc;
            border-bottom: 1px solid #e9edf2;
            font-weight: 700;
            color: #1e293b;
        }

        .list-item {
            padding: 20px 24px;
            border-bottom: 1px solid #e9edf2;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .list-item:last-child {
            border-bottom: none;
        }

        .item-info {
            flex: 1;
            min-width: 250px;
        }

        .item-title {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .item-meta {
            font-size: 14px;
            color: #64748b;
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            align-items: center;
        }

        .item-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 13px;
            border-radius: 8px;
        }

        .badge {
            background: #f0f4fa;
            color: #1a4d8c;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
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
            background: #dbeafe;
            color: #1e40af;
        }

        .badge-romance {
            background: #fce4e9;
            color: #b81b5b;
        }

        .badge-divorce {
            background: #fee2e2;
            color: #b91c1c;
        }

        .badge-work {
            background: #ede9fe;
            color: #6d28d9;
        }

        .badge-current {
            background: #dcfce7;
            color: #166534;
        }

        .badge-award {
            background: #fef3c7;
            color: #92400e;
        }

        .badge-gold {
            background: #fbbf24;
            color: #1e293b;
        }

        .badge-silver {
            background: #e5e7eb;
            color: #1e293b;
        }

        .badge-bronze {
            background: #d97706;
            color: white;
        }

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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 48px;
        }

        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 24px;
            border: 1px solid #e9edf2;
            text-align: center;
            transition: all 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px -8px rgba(26, 77, 140, 0.15);
        }

        .stat-icon {
            font-size: 32px;
            margin-bottom: 12px;
        }

        .stat-value {
            font-size: 36px;
            font-weight: 700;
            color: #1a4d8c;
            line-height: 1.2;
            margin-bottom: 4px;
        }

        .stat-label {
            font-size: 14px;
            color: #64748b;
        }

        .awards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }

        .award-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e9edf2;
            display: flex;
            gap: 16px;
            align-items: flex-start;
            transition: all 0.2s;
        }

        .award-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 16px -4px rgba(251, 191, 36, 0.2);
            border-color: #fbbf24;
        }

        .award-icon {
            width: 60px;
            height: 60px;
            background: #fef3c7;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            color: #fbbf24;
            overflow: hidden;
        }

        .award-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .award-info {
            flex: 1;
        }

        .award-name {
            font-size: 18px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .award-type {
            font-size: 12px;
            color: #64748b;
            margin-bottom: 4px;
            text-transform: uppercase;
        }

        .award-desc {
            font-size: 13px;
            color: #64748b;
            margin-bottom: 8px;
        }

        .award-stats {
            display: flex;
            gap: 12px;
            font-size: 12px;
            color: #1e293b;
        }

        .award-stats span {
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 12px;
        }

        .citizen-awards-strip {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
            padding: 8px 0;
        }

        .award-icon-wrapper {
            position: relative;
            display: inline-block;
            cursor: help;
        }

        .award-icon-small {
            width: 44px;
            height: 44px;
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            border: 2px solid #fbbf24;
            transition: all 0.2s ease;
            overflow: hidden;
        }

        .award-icon-small:hover {
            transform: scale(1.1);
            box-shadow: 0 4px 12px rgba(251, 191, 36, 0.3);
        }

        .award-icon-small img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .award-tooltip {
            display: none;
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            margin-bottom: 12px;
            background: #1e293b;
            color: white;
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 12px;
            min-width: 220px;
            z-index: 1000;
            box-shadow: 0 8px 20px rgba(0,0,0,0.3);
            pointer-events: none;
            animation: fadeIn 0.2s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateX(-50%) translateY(10px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        .award-tooltip:after {
            content: '';
            position: absolute;
            top: 100%;
            left: 50%;
            transform: translateX(-50%);
            width: 0;
            height: 0;
            border-left: 8px solid transparent;
            border-right: 8px solid transparent;
            border-top: 8px solid #1e293b;
        }

        .tooltip-title {
            font-weight: 700;
            color: #fbbf24;
            margin-bottom: 4px;
            font-size: 13px;
        }

        .tooltip-date {
            font-size: 11px;
            opacity: 0.8;
            display: flex;
            align-items: center;
            gap: 4px;
            margin-bottom: 6px;
        }

        .tooltip-reason {
            font-size: 11px;
            color: #e2e8f0;
            line-height: 1.4;
            max-width: 250px;
            white-space: normal;
            word-wrap: break-word;
            border-top: 1px solid rgba(255,255,255,0.2);
            padding-top: 6px;
            margin-top: 4px;
        }

        .award-icon-wrapper:hover .award-tooltip {
            display: block;
        }

        .award-add-button {
            background: #f1f5f9;
            border: 1px dashed #94a3b8;
            color: #475569;
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            text-decoration: none;
            transition: all 0.2s;
        }

        .award-add-button:hover {
            background: #fbbf24;
            border-color: #fbbf24;
            color: #1e293b;
            transform: scale(1.1);
        }

        .mini-award-icons {
            display: inline-flex;
            gap: 2px;
            margin-left: 4px;
            vertical-align: middle;
        }

        .mini-award-icon {
            width: 20px;
            height: 20px;
            background: #fef3c7;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            border: 1px solid #fbbf24;
            overflow: hidden;
        }

        .mini-award-icon img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 3px;
        }

        .modules-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
            margin: 32px 0;
        }

        .module-card {
            background: white;
            border-radius: 24px;
            overflow: hidden;
            border: 1px solid #e9edf2;
            transition: all 0.3s;
            display: flex;
            flex-direction: column;
        }

        .module-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 30px -10px rgba(26, 77, 140, 0.2);
            border-color: #1a4d8c;
        }

        .module-header {
            padding: 24px 24px 16px;
            background: linear-gradient(135deg, #f8fafc, #ffffff);
            border-bottom: 1px solid #e9edf2;
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .module-icon {
            width: 56px;
            height: 56px;
            background: #f0f4fa;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            color: #1a4d8c;
        }

        .module-title {
            font-size: 20px;
            font-weight: 700;
            color: #1e293b;
        }

        .module-body {
            padding: 20px 24px;
            flex: 1;
        }

        .module-desc {
            color: #64748b;
            margin-bottom: 16px;
            font-size: 14px;
            line-height: 1.6;
        }

        .module-stats {
            display: flex;
            gap: 16px;
            margin-bottom: 20px;
        }

        .module-stat {
            flex: 1;
            background: #f8fafc;
            border-radius: 12px;
            padding: 12px;
            text-align: center;
        }

        .module-stat-value {
            font-size: 24px;
            font-weight: 700;
            color: #1a4d8c;
            line-height: 1.2;
        }

        .module-stat-label {
            font-size: 12px;
            color: #64748b;
        }

        .module-footer {
            padding: 16px 24px;
            background: #f8fafc;
            border-top: 1px solid #e9edf2;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .module-link {
            color: #1a4d8c;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .module-link:hover {
            gap: 10px;
        }

        .footer {
            margin-top: 60px;
            padding: 24px 0;
            border-top: 1px solid #e9edf2;
            font-size: 13px;
            color: #64748b;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin: 20px 0;
        }

        .summary-card {
            background: white;
            border-radius: 16px;
            padding: 16px;
            border: 1px solid #e9edf2;
        }

        .summary-title {
            font-size: 14px;
            color: #64748b;
            margin-bottom: 8px;
        }

        .summary-value {
            font-size: 24px;
            font-weight: 700;
            color: #1a4d8c;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .summary-sub {
            font-size: 13px;
            color: #64748b;
            margin-top: 4px;
        }

        .marriage-banner {
            background: linear-gradient(135deg, #fff5f9, #ffe4ec);
            border-radius: 20px;
            padding: 24px;
            margin: 20px 0;
            border: 2px solid #ffb6c1;
            text-align: center;
        }

        .marriage-icon {
            font-size: 48px;
            margin-bottom: 16px;
        }

        .couple-names {
            font-size: 32px;
            font-weight: 700;
            color: #b81b5b;
            margin-bottom: 8px;
        }

        .marriage-date {
            font-size: 18px;
            color: #666;
        }

        .divorce-banner {
            background: linear-gradient(135deg, #fff2f2, #ffe5e5);
            border-radius: 20px;
            padding: 24px;
            margin: 20px 0;
            border: 2px solid #fecaca;
            text-align: center;
        }

        .work-stats {
            background: #f5f3ff;
            border-radius: 16px;
            padding: 20px;
            margin: 20px 0;
            border: 1px solid #ddd6fe;
        }

        .work-timeline {
            position: relative;
            padding-left: 30px;
        }

        .work-timeline:before {
            content: '';
            position: absolute;
            left: 8px;
            top: 8px;
            bottom: 8px;
            width: 2px;
            background: #cbd5e1;
        }

        .timeline-item {
            position: relative;
            padding-bottom: 20px;
        }

        .timeline-item:before {
            content: '';
            position: absolute;
            left: -26px;
            top: 4px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #8b5cf6;
            border: 2px solid white;
        }

        .timeline-item.current:before {
            background: #10b981;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        @media (max-width: 768px) {
            .hero {
                padding: 32px 24px;
            }
            .hero-content h1 {
                font-size: 32px;
            }
            .hero-stats {
                width: 100%;
            }
            .modules-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container header-content">
            <div class="logo-area">
                <div class="logo-icon">CRS</div>
                <div class="logo-text">Citizen Registration <span>· Official</span></div>
            </div>
            <div class="header-actions">
                <a href="?action=start" class="header-link">Главная</a>
                <a href="?action=register" class="header-link"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Гражданин</a>
                <a href="?action=add_work_experience_form" class="header-link"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> Опыт работы</a>
                <a href="?action=marriage_register" class="header-link"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> Брак</a>
                <a href="?action=awards" class="header-link"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Награды</a>
                <a href="?action=search_citizen" class="header-link"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/></svg> Поиск</a>
                <a href="?action=list_citizens" class="header-link"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9z"/><path d="M15 4.5h2a2 2 0 0 1 2 2V20a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2h2"/><path d="M9 11.5h6"/><path d="M9 15.5h6"/></svg> Список</a>
            </div>
        </div>
    </div>

    <div class="container">
        <?php if ($action === 'start'): ?>
            <div class="hero">
                <div class="hero-content">
                    <h1>Система регистрации граждан</h1>
                    <p>Единый портал управления данными Королевства Нэц</p>
                    <div class="hero-buttons">
                        <a href="?action=register" class="btn btn-primary"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Регистрация гражданина</a>
                        <a href="?action=add_work_experience_form" class="btn btn-work"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> Добавить опыт работы</a>
                        <a href="?action=marriage_register" class="btn btn-romance"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> Регистрация брака</a>
                        <a href="?action=awards" class="btn btn-award"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Управление наградами</a>
                    </div>
                </div>
                <div class="hero-stats">
                    <div class="stats-number"><?php echo $stats['citizens']; ?></div>
                    <div class="stats-label">граждан в системе</div>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg></div>
                    <div class="stat-value"><?php echo $stats['citizens']; ?></div>
                    <div class="stat-label">Граждане</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg></div>
                    <div class="stat-value"><?php echo $work_stats['total_jobs']; ?></div>
                    <div class="stat-label">Всего мест работы</div>
                    <div style="font-size: 12px; color: #64748b;">
                        В среднем: <?php echo $work_stats['average_jobs_per_citizen']; ?> на гражданина
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg></div>
                    <div class="stat-value"><?php echo $marriage_stats['total']; ?></div>
                    <div class="stat-label">Всего браков</div>
                    <div style="font-size: 12px; color: #64748b;">
                        <?php echo $marriage_stats['active']; ?> активных · <?php echo $marriage_stats['divorced']; ?> разводов
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg></div>
                    <div class="stat-value"><?php echo $awards_stats['total_awards']; ?></div>
                    <div class="stat-label">Всего награждений</div>
                    <div style="font-size: 12px; color: #64748b;">
                        <?php echo $awards_stats['total_types']; ?> типов наград
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg></div>
                    <div class="stat-value"><?php echo $stats['legal_entities']; ?></div>
                    <div class="stat-label">Юридические лица</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></div>
                    <div class="stat-value"><?php echo $stats['properties']; ?></div>
                    <div class="stat-label">Объекты недвижимости</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg></div>
                    <div class="stat-value"><?php echo $stats['settlements']; ?></div>
                    <div class="stat-label">Населённые пункты</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-9"/><path d="M9.5 21v-9"/><path d="M14.5 21v-9"/><path d="M19 21v-9"/><path d="M3 12h18"/><path d="M4 12 12 5l8 7"/><path d="M12 3v2"/></svg></div>
                    <?php
                    $banking_cards_count = 0;
                    $banking_accounts_count = 0;
                    if (is_dir('banking/accounts')) {
                        $banking_accounts_count = count(glob("banking/accounts/*.json"));
                    }
                    if (is_dir('banking/cards')) {
                        $banking_cards_count = count(glob("banking/cards/*.json"));
                    }
                    ?>
                    <div class="stat-value"><?php echo $banking_accounts_count; ?></div>
                    <div class="stat-label">Банковских счетов</div>
                    <div style="font-size: 12px; color: #64748b; margin-top: 4px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/></svg> <?php echo $banking_cards_count; ?> карт
                    </div>
                </div>
            </div>

            <div class="section-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 8-9-5-9 5v8l9 5 9-5z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/></svg> Модули системы</div>
            <div class="modules-grid">
                <div class="module-card">
                    <div class="module-header">
                        <div class="module-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 21v-1a5.5 5.5 0 0 1 5.5-5.5h2a5.5 5.5 0 0 1 5.5 5.5v1"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18.5 14.8a5.5 5.5 0 0 1 3 5v1.2"/></svg></div>
                        <div class="module-title">CRS Core</div>
                    </div>
                    <div class="module-body">
                        <div class="module-desc">
                            Основной модуль регистрации и управления гражданами. Включает данные о личности, трудовом стаже и базовую информацию.
                        </div>
                        <div class="module-stats">
                            <div class="module-stat">
                                <div class="module-stat-value"><?php echo $stats['citizens']; ?></div>
                                <div class="module-stat-label">Граждан</div>
                            </div>
                        </div>
                    </div>
                    <div class="module-footer">
                        <span class="badge">Текущий модуль</span>
                        <a href="?action=list_citizens" class="module-link">Перейти →</a>
                    </div>
                </div>

                <div class="module-card">
                    <div class="module-header">
                        <div class="module-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-8"/><path d="M9.5 21v-8"/><path d="M14.5 21v-8"/><path d="M19 21v-8"/><path d="M3 13h18"/><path d="M4 13 12 4l8 9"/></svg></div>
                        <div class="module-title">Legal Entities</div>
                    </div>
                    <div class="module-body">
                        <div class="module-desc">
                            Реестр юридических лиц всех форм собственности: от народных предприятий до политических партий и профсоюзов.
                        </div>
                        <div class="module-stats">
                            <div class="module-stat">
                                <div class="module-stat-value"><?php echo $stats['legal_entities']; ?></div>
                                <div class="module-stat-label">Юрлиц</div>
                            </div>
                        </div>
                    </div>
                    <div class="module-footer">
                        <a href="legal_entities.php" class="module-link">Перейти в модуль →</a>
                    </div>
                </div>

                <div class="module-card">
                    <div class="module-header">
                        <div class="module-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></div>
                        <div class="module-title">Properties</div>
                    </div>
                    <div class="module-body">
                        <div class="module-desc">
                            Реестр объектов недвижимости с детальной информацией: адреса, владельцы, стоимость, округа и статистика.
                        </div>
                        <div class="module-stats">
                            <div class="module-stat">
                                <div class="module-stat-value"><?php echo $stats['properties']; ?></div>
                                <div class="module-stat-label">Объектов</div>
                            </div>
                        </div>
                    </div>
                    <div class="module-footer">
                        <a href="properties.php" class="module-link">Перейти в модуль →</a>
                    </div>
                </div>

                <div class="module-card">
                    <div class="module-header">
                        <div class="module-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg></div>
                        <div class="module-title">Settlements</div>
                    </div>
                    <div class="module-body">
                        <div class="module-desc">
                            Управление населёнными пунктами: города, посёлки, деревни с гербами, статусами и историческими данными.
                        </div>
                        <div class="module-stats">
                            <div class="module-stat">
                                <div class="module-stat-value"><?php echo $stats['settlements']; ?></div>
                                <div class="module-stat-label">Нас. пунктов</div>
                            </div>
                        </div>
                    </div>
                    <div class="module-footer">
                        <a href="settlements_module.php" class="module-link">Перейти в модуль →</a>
                    </div>
                </div>

                <div class="module-card">
                    <div class="module-header">
                        <div class="module-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg></div>
                        <div class="module-title">CRS Rent</div>
                    </div>
                    <div class="module-body">
                        <div class="module-desc">
                            Управление государственной арендой жилья, подача заявок, оплата аренды и регистрация нарушений.
                        </div>
                        <div class="module-stats">
                            <div class="module-stat">
                                <div class="module-stat-value"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h6l-1 8 9-12h-6z"/></svg></div>
                                <div class="module-stat-label">Активный</div>
                            </div>
                        </div>
                    </div>
                    <div class="module-footer">
                        <a href="housing.php" class="module-link">Перейти в модуль →</a>
                    </div>
                </div>

                <div class="module-card">
                    <div class="module-header">
                        <div class="module-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M6 21V5a1 1 0 0 1 1-1h2v17"/><path d="M9 8h11l2 4h-9"/><path d="M18 12v3"/><path d="M16.5 17h3l-1.5 4z"/></svg></div>
                        <div class="module-title">Register Housing</div>
                    </div>
                    <div class="module-body">
                        <div class="module-desc">
                            Регистрация нового жилья в системе, включая массовую регистрацию квартир в многоквартирных домах.
                        </div>
                    </div>
                    <div class="module-footer">
                        <a href="register_housing.php" class="module-link">Перейти в модуль →</a>
                    </div>
                </div>

                <div class="module-card">
                    <div class="module-header">
                        <div class="module-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-9"/><path d="M9.5 21v-9"/><path d="M14.5 21v-9"/><path d="M19 21v-9"/><path d="M3 12h18"/><path d="M4 12 12 5l8 7"/><path d="M12 3v2"/></svg></div>
                        <div class="module-title">CRS Banking</div>
                    </div>
                    <div class="module-body">
                        <div class="module-desc">
                            Полноценный банковский модуль: счета, кредиты, карты, переводы, валютные операции. 
                            Интеграция с гражданами, юрлицами и недвижимостью.
                        </div>
                        <div class="module-stats">
                            <?php
                            $banking_stats = ['accounts' => 0, 'banks' => 0, 'loans' => 0];
                            if (file_exists('banking.php')) {
                                $banking_dir = 'banking/accounts';
                                if (is_dir($banking_dir)) {
                                    $banking_stats['accounts'] = count(glob("$banking_dir/*.json"));
                                }
                                $banks_dir = 'banking/banks';
                                if (is_dir($banks_dir)) {
                                    $banking_stats['banks'] = count(glob("$banks_dir/*.json"));
                                }
                                $loans_dir = 'banking/loans';
                                if (is_dir($loans_dir)) {
                                    $banking_stats['loans'] = count(glob("$loans_dir/*.json"));
                                }
                            }
                            ?>
                            <div class="module-stat">
                                <div class="module-stat-value"><?php echo $banking_stats['accounts']; ?></div>
                                <div class="module-stat-label">Счетов</div>
                            </div>
                            <div class="module-stat">
                                <div class="module-stat-value"><?php echo $banking_stats['banks']; ?></div>
                                <div class="module-stat-label">Банков</div>
                            </div>
                            <div class="module-stat">
                                <div class="module-stat-value"><?php echo $banking_stats['loans']; ?></div>
                                <div class="module-stat-label">Кредитов</div>
                            </div>
                        </div>
                    </div>
                    <div class="module-footer">
                        <?php if (file_exists('banking.php')): ?>
                            <span class="badge badge-success">Активен</span>
                        <?php else: ?>
                            <span class="badge badge-warning">Не установлен</span>
                        <?php endif; ?>
                        <a href="banking.php" class="module-link">Перейти в модуль →</a>
                    </div>
                </div>
            </div>

            <div class="section-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6l-1 6 3.5 3.5H6.5L10 10z"/><path d="M12 13.5V21"/></svg> Последние записи граждан</div>
            <div class="list-container">
                <div class="list-header">Недавно зарегистрированные граждане</div>
                <?php 
                $recent = array_slice($citizens, -5);
                foreach ($recent as $citizen): 
                ?>
                <div class="list-item">
                    <div class="item-info">
                        <div class="item-title"><?php echo $citizen['name'] . ' ' . $citizen['surname']; ?></div>
                        <div class="item-meta">
                            <span>ID: <?php echo $citizen['id']; ?></span>
                            <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo $citizen['residence']; ?></span>
                            <?php if (!empty($citizen['phone'])): ?>
                                <span><?php echo $citizen['phone']; ?></span>
                            <?php endif; ?>
                            <?php if (!empty($citizen['work_experience'])): ?>
                                <span class="badge badge-work"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> <?php echo count($citizen['work_experience']); ?> мест работы</span>
                            <?php endif; ?>
                            <?php if (!empty($citizen['current_marriage'])): ?>
                                <span class="badge badge-romance"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> В браке</span>
                            <?php endif; ?>
                            <?php if (!empty($citizen['awards'])): ?>
                                <span class="badge badge-award"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> <?php echo count($citizen['awards']); ?> наград</span>
                                <span class="mini-award-icons">
                                    <?php 
                                    $display_count = min(3, count($citizen['awards']));
                                    for ($i = 0; $i < $display_count; $i++):
                                        $award = $citizen['awards'][$i];
                                        $award_info = getAwardInfo($award['award_id']);
                                    ?>
                                    <span class="mini-award-icon" title="<?php echo $award['award_name']; ?> (<?php echo date('d.m.Y', strtotime($award['date'])); ?>)">
                                        <?php if ($award_info && !empty($award_info['icon']) && file_exists($award_info['icon'])): ?>
                                            <img src="<?php echo $award_info['icon']; ?>" alt="<?php echo $award['award_name']; ?>">
                                        <?php else: ?>
                                            <?php 
                                            $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg>';
                                            if (($award['award_type'] ?? '') === 'order') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg>';
                                            else if (($award['award_type'] ?? '') === 'honorary_title') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11a2 2 0 0 1 2 2v12a2 2 0 0 0 2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 0-2-2h1z" transform="translate(1 0)"/><path d="M9 8h6"/><path d="M9 12h6"/></svg>';
                                            else if (($award['award_type'] ?? '') === 'certificate') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6"/><path d="M9 17h6"/></svg>';
                                            echo $type_icon;
                                            ?>
                                        <?php endif; ?>
                                    </span>
                                    <?php endfor; ?>
                                    <?php if (count($citizen['awards']) > 3): ?>
                                        <span style="font-size: 11px; color: #64748b;">+<?php echo count($citizen['awards']) - 3; ?></span>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="item-actions">
                        <a href="?action=view_citizen&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-outline btn-sm">Подробнее</a>
                        <a href="?action=add_work_experience_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-work btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> +Стаж</a>
                        <a href="?action=award_citizen_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-award btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> +Награда</a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

        <?php elseif ($action === 'awards'): ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Управление наградами</div>
                
                <div class="stats-grid" style="margin-bottom: 32px;">
                    <div class="stat-card">
                        <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg></div>
                        <div class="stat-value"><?php echo $awards_stats['total_awards']; ?></div>
                        <div class="stat-label">Всего награждений</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9z"/><path d="M15 4.5h2a2 2 0 0 1 2 2V20a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2h2"/><path d="M9 11.5h6"/><path d="M9 15.5h6"/></svg></div>
                        <div class="stat-value"><?php echo $awards_stats['total_types']; ?></div>
                        <div class="stat-label">Типов наград</div>
                    </div>
                    <?php foreach ($awards_stats['by_type'] as $type => $count): ?>
                    <div class="stat-card">
                        <div class="stat-icon"><?php 
                            echo $type === 'medal' ? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg>' : ($type === 'order' ? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg>' : '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 2.7 5.6 6.1.8-4.5 4.2 1.1 6L12 16.8 6.6 19.6l1.1-6L3.2 9.4l6.1-.8z"/></svg>'); 
                        ?></div>
                        <div class="stat-value"><?php echo $count; ?></div>
                        <div class="stat-label"><?php 
                            echo $type === 'medal' ? 'Медалей' : ($type === 'order' ? 'Орденов' : 'Других'); 
                        ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div style="margin-bottom: 40px;">
                    <h3 style="margin-bottom: 20px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Создание новой награды</h3>
                    <form action="?action=create_award" method="post" enctype="multipart/form-data" style="background: #f8fafc; padding: 24px; border-radius: 16px;">
                        <div class="form-group">
                            <label class="form-label">Название награды *</label>
                            <input type="text" name="name" class="form-control" required placeholder="Например: Орден Мужества">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Описание</label>
                            <textarea name="description" class="form-control" rows="3" placeholder="Описание награды и заслуг"></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Тип награды</label>
                            <select name="type" class="form-control">
                                <option value="medal">Медаль</option>
                                <option value="order">Орден</option>
                                <option value="honorary_title">Почётное звание</option>
                                <option value="certificate">Грамота</option>
                                <option value="other">Другое</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Иконка награды (PNG, JPG, GIF, SVG)</label>
                            <input type="file" name="icon" class="form-control" accept="image/png,image/jpeg,image/gif,image/svg+xml">
                            <small style="color: #64748b;">Рекомендуемый размер: 64x64 пикселя</small>
                        </div>
                        
                        <button type="submit" class="btn-award-submit"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Создать награду</button>
                    </form>
                </div>

                <h3 style="margin-bottom: 20px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9z"/><path d="M15 4.5h2a2 2 0 0 1 2 2V20a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2h2"/><path d="M9 11.5h6"/><path d="M9 15.5h6"/></svg> Существующие награды</h3>
                <div class="awards-grid">
                    <?php foreach ($awards as $award): ?>
                    <div class="award-card">
                        <div class="award-icon">
                            <?php if ($award['icon'] && file_exists($award['icon'])): ?>
                                <img src="<?php echo $award['icon']; ?>" alt="<?php echo $award['name']; ?>">
                            <?php else: ?>
                                <?php 
                                echo $award['type'] === 'medal' ? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg>' : 
                                     ($award['type'] === 'order' ? '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg>' : '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 2.7 5.6 6.1.8-4.5 4.2 1.1 6L12 16.8 6.6 19.6l1.1-6L3.2 9.4l6.1-.8z"/></svg>'); 
                                ?>
                            <?php endif; ?>
                        </div>
                        <div class="award-info">
                            <div class="award-name"><?php echo $award['name']; ?></div>
                            <div class="award-type"><?php echo $award['type']; ?></div>
                            <div class="award-desc"><?php echo $award['description']; ?></div>
                            <div class="award-stats">
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg> Вручена: <?php echo $award['total_awarded']; ?> раз</span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg> <?php echo date('d.m.Y', strtotime($award['created_at'])); ?></span>
                            </div>
                        </div>
                        <div style="display: flex; gap: 4px; flex-direction: column;">
                            <a href="?action=edit_award_form&award_id=<?php echo $award['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a>
                            <form action="?action=delete_award" method="post" onsubmit="return confirm('Удалить награду? Это действие нельзя отменить.')">
                                <input type="hidden" name="award_id" value="<?php echo $award['id']; ?>">
                                <button type="submit" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($awards_stats['recent_awards'])): ?>
                <h3 style="margin: 40px 0 20px;"> Последние награждения</h3>
                <div class="list-container">
                    <?php foreach ($awards_stats['recent_awards'] as $award): ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-title">
                                <?php echo $award['award_name']; ?>
                                <span class="badge badge-award"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg></span>
                            </div>
                            <div class="item-meta">
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg> <?php echo date('d.m.Y', strtotime($award['date'])); ?></span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> <?php echo $award['reason']; ?></span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6"/><path d="M9 17h6"/></svg> <?php echo $award['document_number']; ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

        <?php elseif ($action === 'edit_award_form' && isset($_GET['award_id'])): ?>
            <?php 
            $award = getAwardInfo(sanitizeInput($_GET['award_id']));
            if ($award): 
            ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактирование награды</div>
                <form action="?action=edit_award" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="award_id" value="<?php echo $award['id']; ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Название награды</label>
                        <input type="text" name="name" class="form-control" value="<?php echo $award['name']; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Описание</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo $award['description']; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Тип награды</label>
                        <select name="type" class="form-control">
                            <option value="medal" <?php echo $award['type'] === 'medal' ? 'selected' : ''; ?>>Медаль</option>
                            <option value="order" <?php echo $award['type'] === 'order' ? 'selected' : ''; ?>>Орден</option>
                            <option value="honorary_title" <?php echo $award['type'] === 'honorary_title' ? 'selected' : ''; ?>>Почётное звание</option>
                            <option value="certificate" <?php echo $award['type'] === 'certificate' ? 'selected' : ''; ?>>Грамота</option>
                            <option value="other" <?php echo $award['type'] === 'other' ? 'selected' : ''; ?>>Другое</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Текущая иконка</label>
                        <?php if ($award['icon'] && file_exists($award['icon'])): ?>
                            <div style="margin: 10px 0;">
                                <img src="<?php echo $award['icon']; ?>" alt="Иконка" style="max-width: 64px; max-height: 64px;">
                            </div>
                        <?php endif; ?>
                        <input type="file" name="icon" class="form-control" accept="image/png,image/jpeg,image/gif,image/svg+xml">
                        <small style="color: #64748b;">Оставьте пустым, чтобы оставить текущую иконку</small>
                    </div>
                    
                    <button type="submit" class="btn-award-submit"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h11l3 3v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><rect x="7" y="3" width="8" height="6" rx="1"/><rect x="7" y="13" width="10" height="8"/></svg> Сохранить изменения</button>
                    <a href="?action=awards" class="btn btn-outline" style="margin-left: 12px;">↩ Отмена</a>
                </form>
            </div>
            <?php else: ?>
                <div class="alert alert-danger"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Награда не найдена</div>
            <?php endif; ?>

        <?php elseif ($action === 'award_citizen_form' && isset($_GET['citizen_id'])): ?>
            <?php 
            $citizen = viewCitizen(sanitizeInput($_GET['citizen_id']));
            if ($citizen): 
            ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Награждение гражданина</div>
                <div style="background: #f8fafc; padding: 16px; border-radius: 12px; margin-bottom: 24px;">
                    <strong>Гражданин:</strong> <?php echo $citizen['name'] . ' ' . $citizen['surname']; ?> (ID: <?php echo $citizen['id']; ?>)
                </div>
                
                <form action="?action=award_citizen" method="post">
                    <input type="hidden" name="citizen_id" value="<?php echo $citizen['id']; ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Выберите награду *</label>
                        <select name="award_id" class="form-control" required>
                            <option value="">-- Выберите награду --</option>
                            <?php foreach ($awards as $award): ?>
                            <option value="<?php echo $award['id']; ?>">
                                <?php echo $award['name']; ?> (<?php echo $award['type']; ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Дата награждения *</label>
                        <input type="date" name="date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Основание для награждения *</label>
                        <textarea name="reason" class="form-control" rows="3" required 
                                  placeholder="Например: За многолетний добросовестный труд, за заслуги перед Отечеством..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Номер документа (необязательно)</label>
                        <input type="text" name="document_number" class="form-control" 
                               placeholder="Например: Указ №123 от 01.01.2025">
                    </div>
                    
                    <button type="submit" class="btn-award-submit"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Наградить</button>
                    <a href="?action=view_citizen&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-outline" style="margin-left: 12px;">↩ Отмена</a>
                </form>
            </div>
            <?php else: ?>
                <div class="alert alert-danger"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Гражданин не найден</div>
            <?php endif; ?>

        <?php elseif ($action === 'add_work_experience_form'): ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> Добавление опыта работы</div>
                <form action="?action=add_work_experience" method="post">
                    <div class="form-group">
                        <label class="form-label">Гражданин</label>
                        <select name="citizen_id" class="form-control" required>
                            <option value="">Выберите гражданина</option>
                            <?php foreach ($citizens as $citizen): ?>
                            <option value="<?php echo $citizen['id']; ?>" <?php echo (isset($_GET['citizen_id']) && $_GET['citizen_id'] == $citizen['id']) ? 'selected' : ''; ?>>
                                <?php echo $citizen['name'] . ' ' . $citizen['surname'] . ' (ID: ' . $citizen['id'] . ')'; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Место работы / Организация</label>
                        <input type="text" name="workplace" class="form-control" required 
                               placeholder="Например: Министерство финансов, ООО Ромашка">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Должность</label>
                        <input type="text" name="position" class="form-control" required
                               placeholder="Например: Главный специалист, Менеджер">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Тип занятости</label>
                        <select name="work_type" class="form-control">
                            <option value="full_time">Полная занятость</option>
                            <option value="part_time">Частичная занятость</option>
                            <option value="contract">По контракту</option>
                            <option value="internship">Стажировка</option>
                            <option value="self_employed">Самозанятость</option>
                        </select>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div class="form-group">
                            <label class="form-label">Дата начала</label>
                            <input type="date" name="start_date" class="form-control" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Дата окончания</label>
                            <input type="date" name="end_date" class="form-control">
                            <small style="color: #64748b;">Оставьте пустым, если работаете по настоящее время</small>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Описание обязанностей (необязательно)</label>
                        <textarea name="description" class="form-control" rows="3" 
                                  placeholder="Краткое описание должностных обязанностей..."></textarea>
                    </div>
                    
                    <button type="submit" class="btn-work-submit"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> Добавить опыт работы</button>
                </form>
            </div>

        <?php elseif ($action === 'edit_work_experience_form'): ?>
            <?php
            $citizen_id = sanitizeInput($_GET['citizen_id'] ?? '');
            $work_id = sanitizeInput($_GET['work_id'] ?? '');
            $work = getWorkExperienceById($citizen_id, $work_id);
            $citizen = viewCitizen($citizen_id);
            if ($work && $citizen):
            ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактирование опыта работы</div>
                <div style="background: #f8fafc; padding: 16px; border-radius: 12px; margin-bottom: 24px;">
                    <strong>Гражданин:</strong> <?php echo $citizen['name'] . ' ' . $citizen['surname']; ?> (ID: <?php echo $citizen_id; ?>)
                </div>
                
                <form action="?action=edit_work_experience" method="post">
                    <input type="hidden" name="citizen_id" value="<?php echo $citizen_id; ?>">
                    <input type="hidden" name="work_id" value="<?php echo $work_id; ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Место работы / Организация</label>
                        <input type="text" name="workplace" class="form-control" value="<?php echo $work['workplace']; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Должность</label>
                        <input type="text" name="position" class="form-control" value="<?php echo $work['position']; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Тип занятости</label>
                        <select name="work_type" class="form-control">
                            <option value="full_time" <?php echo ($work['work_type'] ?? '') == 'full_time' ? 'selected' : ''; ?>>Полная занятость</option>
                            <option value="part_time" <?php echo ($work['work_type'] ?? '') == 'part_time' ? 'selected' : ''; ?>>Частичная занятость</option>
                            <option value="contract" <?php echo ($work['work_type'] ?? '') == 'contract' ? 'selected' : ''; ?>>По контракту</option>
                            <option value="internship" <?php echo ($work['work_type'] ?? '') == 'internship' ? 'selected' : ''; ?>>Стажировка</option>
                            <option value="self_employed" <?php echo ($work['work_type'] ?? '') == 'self_employed' ? 'selected' : ''; ?>>Самозанятость</option>
                        </select>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div class="form-group">
                            <label class="form-label">Дата начала</label>
                            <input type="date" name="start_date" class="form-control" value="<?php echo $work['start_date']; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Дата окончания</label>
                            <input type="date" name="end_date" class="form-control" value="<?php echo $work['end_date'] ?? ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Описание обязанностей</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo $work['description'] ?? ''; ?></textarea>
                    </div>
                    
                    <button type="submit" class="btn-submit"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h11l3 3v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><rect x="7" y="3" width="8" height="6" rx="1"/><rect x="7" y="13" width="10" height="8"/></svg> Сохранить изменения</button>
                    <a href="?action=view_citizen&citizen_id=<?php echo $citizen_id; ?>" class="btn btn-outline" style="margin-left: 12px;">↩ Отмена</a>
                </form>
            </div>
            <?php else: ?>
                <div class="alert alert-danger"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Запись не найдена</div>
            <?php endif; ?>

        <?php elseif ($action === 'view_citizen' && isset($_GET['citizen_id'])): ?>
            <?php 
            $stats = getCitizenFullStats(sanitizeInput($_GET['citizen_id']));
            $citizen = $stats ? $stats['citizen'] : null;
            if ($citizen): 
            ?>
            <div class="form-container">
                <div class="form-title">Карточка гражданина · ID <?php echo $citizen['id']; ?></div>
                
                <?php if (!empty($stats['active_marriage'])): ?>
                <div style="background: #fff0f5; padding: 20px; border-radius: 16px; margin-bottom: 24px; border: 2px solid #ffb6c1;">
                    <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <span style="font-size: 32px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg></span>
                        <div style="flex: 1;">
                            <strong style="font-size: 18px; color: #b81b5b;">Состоит в браке</strong>
                            <div style="color: #666;">
                                Супруг(а): 
                                <?php 
                                $spouse_id = ($stats['active_marriage']['citizen1_id'] === $citizen['id']) 
                                    ? $stats['active_marriage']['citizen2_id'] 
                                    : $stats['active_marriage']['citizen1_id'];
                                $spouse = viewCitizen($spouse_id);
                                if ($spouse) {
                                    echo $spouse['name'] . ' ' . $spouse['surname'] . ' (ID: ' . $spouse_id . ')';
                                }
                                ?>
                                <br>
                                Дата брака: <?php echo date('d.m.Y', strtotime($stats['active_marriage']['marriage_date'])); ?>
                            </div>
                        </div>
                        <a href="?action=view_marriage&marriage_id=<?php echo $stats['active_marriage']['id']; ?>" class="btn btn-outline btn-sm">Подробнее о браке</a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Блок с наградами (компактное отображение) -->
                <?php if (!empty($citizen['awards'])): ?>
                <div style="background: linear-gradient(135deg, #fef3c7, #fde68a); padding: 20px; border-radius: 16px; margin-bottom: 24px; border: 2px solid #fbbf24;">
                    <div style="display: flex; align-items: center; gap: 20px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 28px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg></span>
                            <strong style="color: #92400e; font-size: 18px;">Награды и поощрения:</strong>
                            <span class="badge badge-award"><?php echo count($citizen['awards']); ?></span>
                        </div>
                        
                        <div class="citizen-awards-strip">
                            <?php foreach ($citizen['awards'] as $award): 
                                $award_info = getAwardInfo($award['award_id']);
                            ?>
                            <div class="award-icon-wrapper">
                                <div class="award-icon-small">
                                    <?php if ($award_info && !empty($award_info['icon']) && file_exists($award_info['icon'])): ?>
                                        <img src="<?php echo $award_info['icon']; ?>" alt="<?php echo $award['award_name']; ?>">
                                    <?php else: ?>
                                        <?php 
                                        $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg>';
                                        if (($award['award_type'] ?? '') === 'order') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg>';
                                        else if (($award['award_type'] ?? '') === 'honorary_title') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11a2 2 0 0 1 2 2v12a2 2 0 0 0 2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 0-2-2h1z" transform="translate(1 0)"/><path d="M9 8h6"/><path d="M9 12h6"/></svg>';
                                        else if (($award['award_type'] ?? '') === 'certificate') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6"/><path d="M9 17h6"/></svg>';
                                        echo $type_icon;
                                        ?>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="award-tooltip">
                                    <div class="tooltip-title"><?php echo $award['award_name']; ?></div>
                                    <div class="tooltip-date"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg> <?php echo date('d.m.Y', strtotime($award['date'])); ?></div>
                                    <?php if (!empty($award['reason'])): ?>
                                    <div class="tooltip-reason"><?php echo $award['reason']; ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($award['document_number'])): ?>
                                    <div style="font-size: 10px; opacity: 0.7; margin-top: 4px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6"/><path d="M9 17h6"/></svg> <?php echo $award['document_number']; ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            
                            <a href="?action=award_citizen_form&citizen_id=<?php echo $citizen['id']; ?>" class="award-add-button" title="Добавить награду"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg></a>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <div style="background: #f8fafc; padding: 16px 20px; border-radius: 16px; margin-bottom: 24px; border: 1px dashed #cbd5e1;">
                    <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 20px; opacity: 0.5;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg></span>
                            <span style="color: #64748b;">Нет наград</span>
                        </div>
                        <a href="?action=award_citizen_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-award btn-sm" style="background: #fbbf24; color: #1e293b; padding: 6px 12px; border-radius: 20px; font-size: 13px; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Добавить награду
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="summary-grid">
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Личные данные</div>
                        <div class="summary-value"><?php echo $citizen['name'] . ' ' . $citizen['surname']; ?></div>
                        <div class="summary-sub"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo $citizen['residence']; ?></div>
                        <?php if (!empty($citizen['current_marriage'])): ?>
                            <div class="summary-sub badge-romance" style="margin-top: 4px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> В браке</div>
                        <?php else: ?>
                            <div class="summary-sub" style="margin-top: 4px;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg> Не в браке</div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> Трудовой стаж</div>
                        <div class="summary-value"><?php echo $stats['work_stats']['years']; ?> г. <?php echo $stats['work_stats']['months']; ?> мес.</div>
                        <div class="summary-sub">
                            <?php echo $stats['work_stats']['jobs_count']; ?> мест работы · 
                            <?php echo $stats['work_stats']['total_days']; ?> дней всего
                        </div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> Браки</div>
                        <div class="summary-value"><?php echo $stats['marriage_count']; ?></div>
                        <div class="summary-sub">
                            <?php if (!empty($stats['active_marriage'])): ?>
                                Активный брак
                            <?php else: ?>
                                Нет активного брака
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Награды</div>
                        <div class="summary-value">
                            <?php echo $stats['awards_count']; ?>
                            <?php if (!empty($citizen['awards'])): ?>
                                <span style="font-size: 14px; color: #64748b;">
                                    <?php 
                                    $medals = 0;
                                    $orders = 0;
                                    foreach ($citizen['awards'] as $a) {
                                        if (($a['award_type'] ?? '') === 'medal') $medals++;
                                        if (($a['award_type'] ?? '') === 'order') $orders++;
                                    }
                                    $parts = [];
                                    if ($medals > 0) $parts[] = "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg>$medals";
                                    if ($orders > 0) $parts[] = "<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg>$orders";
                                    echo implode(' · ', $parts);
                                    ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="summary-sub">
                            <?php 
                            $last_award = !empty($citizen['awards']) ? max(array_column($citizen['awards'], 'date')) : null;
                            if ($last_award) {
                                echo "Последняя: " . date('d.m.Y', strtotime($last_award));
                            } else {
                                echo "Нет наград";
                            }
                            ?>
                        </div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M15 21V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v12"/><path d="M9 7h2"/><path d="M9 11h2"/><path d="M9 15h2"/></svg> Юридические лица</div>
                        <div class="summary-value"><?php echo count($stats['legal_entities']); ?></div>
                        <div class="summary-sub">Капитал: <?php echo number_format($stats['total_legal_entities_capital'], 0, '', ' '); ?> чякө</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg> Недвижимость</div>
                        <div class="summary-value"><?php echo count($stats['properties']); ?></div>
                        <div class="summary-sub">Стоимость: <?php echo number_format($stats['total_properties_value'], 0, '', ' '); ?> чякө</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 21h20"/><path d="M4 21v-8l5-4 5 4v8"/><path d="M14 21v-6h5l1.5 1.5"/><path d="M14 21v-6"/></svg> Аренда</div>
                        <div class="summary-value"><?php echo count($stats['rented_housing']); ?></div>
                        <div class="summary-sub">объектов в аренде</div>
                    </div>
                    
                    <div class="summary-card">
                        <div class="summary-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-9"/><path d="M9.5 21v-9"/><path d="M14.5 21v-9"/><path d="M19 21v-9"/><path d="M3 12h18"/><path d="M4 12 12 5l8 7"/><path d="M12 3v2"/></svg> Банковские счета</div>
                        <div class="summary-value"><?php 
                            $bank_count = 0;
                            if (file_exists('banking/accounts')) {
                                foreach (glob("banking/accounts/*.json") as $file) {
                                    $acc = json_decode(file_get_contents($file), true);
                                    if ($acc['owner_type'] === 'citizen' && $acc['owner_id'] === $citizen['id']) {
                                        $bank_count++;
                                    }
                                }
                            }
                            echo $bank_count; 
                        ?></div>
                        <div class="summary-sub">открыто счетов</div>
                    </div>
                </div>
                
                <div style="display: flex; gap: 24px; margin-bottom: 32px; flex-wrap: wrap;">
                    <div style="flex: 2; min-width: 280px;">
                        <h3 style="margin-bottom: 16px; color: #1a4d8c;">Основные данные</h3>
                        <table style="width: 100%; border-collapse: collapse;">
                            <tr><td style="padding: 8px 0; color: #475569;">Имя</td><td style="font-weight: 600;"><?php echo $citizen['name']; ?></td></tr>
                            <tr><td style="padding: 8px 0; color: #475569;">Фамилия</td><td style="font-weight: 600;"><?php echo $citizen['surname']; ?></td></tr>
                            <tr><td style="padding: 8px 0; color: #475569;">Дата рождения</td><td><?php echo $citizen['birthdate']; ?></td></tr>
                            <tr><td style="padding: 8px 0; color: #475569;">Место рождения</td><td><?php echo $citizen['birthplace']; ?></td></tr>
                            <tr><td style="padding: 8px 0; color: #475569;">Национальность</td><td><?php echo $citizen['nationality']; ?></td></tr>
                            <tr><td style="padding: 8px 0; color: #475569;">Место жительства</td><td><?php echo $citizen['residence']; ?></td></tr>
                            <tr><td style="padding: 8px 0; color: #475569;">Телефон</td>
                                <td style="font-weight: 600;">
                                    <?php echo !empty($citizen['phone']) ? $citizen['phone'] : '<span style="color: #94a3b8;">не указан</span>'; ?>
                                </td>
                            </tr>
                        </table>
                        <div style="margin-top: 20px; display: flex; gap: 8px; flex-wrap: wrap;">
                            <a href="?action=edit_citizen&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-primary btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактировать</a>
                            <a href="?action=add_work_experience_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-work btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> Добавить стаж</a>
                            <a href="?action=award_citizen_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-award btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> Наградить</a>
                            <?php if (empty($citizen['current_marriage'])): ?>
                            <a href="?action=marriage_register&citizen1=<?php echo $citizen['id']; ?>" class="btn btn-romance btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> Вступить в брак</a>
                            <?php endif; ?>
                            <form action="?action=delete_citizen" method="post" style="display: inline;">
                                <input type="hidden" name="citizen_id" value="<?php echo $citizen['id']; ?>">
                                <button type="submit" class="btn btn-outline btn-sm" onclick="return confirm('Удалить гражданина? Все связанные данные будут потеряны.')"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg> Удалить</button>
                            </form>
                        </div>
                    </div>
                    <div style="flex: 1; background: #f8fafc; padding: 20px; border-radius: 16px;">
                        <h4 style="margin-bottom: 16px;">Статистика</h4>
                        <div style="margin-bottom: 12px;">
                            <span class="badge badge-info">Мест работы: <?php echo $stats['work_experience_count']; ?></span>
                        </div>
                        <div style="margin-bottom: 12px;">
                            <span class="badge badge-award">Наград: <?php echo $stats['awards_count']; ?></span>
                        </div>
                        <div style="margin-bottom: 12px;">
                            <span class="badge badge-success">Юрлиц: <?php echo count($stats['legal_entities']); ?></span>
                        </div>
                        <div style="margin-bottom: 12px;">
                            <span class="badge badge-warning">Недвижимость: <?php echo count($stats['properties']); ?></span>
                        </div>
                        <div style="margin-bottom: 12px;">
                            <span class="badge">Аренда: <?php echo count($stats['rented_housing']); ?></span>
                        </div>
                        <div style="margin-bottom: 12px;">
                            <span class="badge badge-romance">Браков: <?php echo $stats['marriage_count']; ?></span>
                        </div>
                    </div>
                </div>

                <?php if (!empty($stats['work_experience'])): ?>
                <h3 style="margin: 32px 0 16px; color: #1a4d8c;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> Трудовой стаж 
                    <span class="badge badge-work" style="margin-left: 12px;">
                        Всего: <?php echo $stats['work_stats']['years']; ?> лет <?php echo $stats['work_stats']['months']; ?> месяцев
                    </span>
                </h3>
                
                <div class="work-stats">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px;">
                        <div>
                            <div style="font-size: 13px; color: #64748b;">Всего дней стажа</div>
                            <div style="font-size: 24px; font-weight: 700; color: #8b5cf6;"><?php echo $stats['work_stats']['total_days']; ?></div>
                        </div>
                        <div>
                            <div style="font-size: 13px; color: #64748b;">Лет</div>
                            <div style="font-size: 24px; font-weight: 700; color: #8b5cf6;"><?php echo $stats['work_stats']['years']; ?></div>
                        </div>
                        <div>
                            <div style="font-size: 13px; color: #64748b;">Месяцев</div>
                            <div style="font-size: 24px; font-weight: 700; color: #8b5cf6;"><?php echo $stats['work_stats']['months']; ?></div>
                        </div>
                        <div>
                            <div style="font-size: 13px; color: #64748b;">Мест работы</div>
                            <div style="font-size: 24px; font-weight: 700; color: #8b5cf6;"><?php echo $stats['work_experience_count']; ?></div>
                        </div>
                    </div>
                </div>
                
                <div class="list-container">
                    <?php foreach ($stats['work_experience'] as $work): 
                        $is_current = empty($work['end_date']) || $work['end_date'] === '';
                    ?>
                    <div class="list-item" style="<?php echo $is_current ? 'background: #f0fdf4;' : ''; ?>">
                        <div class="item-info">
                            <div class="item-title">
                                <?php echo $work['workplace']; ?> · <?php echo $work['position']; ?>
                                <?php if ($is_current): ?>
                                    <span class="badge badge-current">Текущее место работы</span>
                                <?php endif; ?>
                                <?php if (isset($work['work_type'])): ?>
                                    <span class="badge badge-work"><?php 
                                        $types = ['full_time' => 'Полный день', 'part_time' => 'Частичная', 'contract' => 'Контракт', 'internship' => 'Стажировка', 'self_employed' => 'Самозанятость'];
                                        echo $types[$work['work_type']] ?? $work['work_type'];
                                    ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="item-meta">
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg> <?php echo date('d.m.Y', strtotime($work['start_date'])); ?> – 
                                    <?php echo $is_current ? 'настоящее время' : date('d.m.Y', strtotime($work['end_date'])); ?></span>
                                <?php if (!empty($work['description'])): ?>
                                    <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> <?php echo $work['description']; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="item-actions">
                            <a href="?action=edit_work_experience_form&citizen_id=<?php echo $citizen['id']; ?>&work_id=<?php echo $work['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a>
                            <form action="?action=delete_work_experience" method="post" style="display:inline;">
                                <input type="hidden" name="citizen_id" value="<?php echo $citizen['id']; ?>">
                                <input type="hidden" name="work_id" value="<?php echo $work['id']; ?>">
                                <button type="submit" class="btn btn-outline btn-sm" onclick="return confirm('Удалить запись о работе?')"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13"/><path d="M10 11v6"/><path d="M14 11v6"/></svg></button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div style="text-align: center; padding: 40px; background: #f8fafc; border-radius: 16px; margin: 20px 0;">
                    <div style="margin-bottom: 16px; color: #94a3b8;"><svg class="ico" style="width: 48px; height: 48px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg></div>
                    <h3 style="margin-bottom: 8px;">Нет записей о трудовом стаже</h3>
                    <p style="color: #64748b; margin-bottom: 20px;">Добавьте информацию о местах работы гражданина</p>
                    <a href="?action=add_work_experience_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-work"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Добавить опыт работы</a>
                </div>
                <?php endif; ?>

                <?php if (!empty($stats['marriages'])): ?>
                <h3 style="margin: 32px 0 16px; color: #1a4d8c;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> История браков</h3>
                <div class="list-container">
                    <?php foreach ($stats['marriages'] as $marriage): 
                        $is_active = ($marriage['status'] === 'active');
                        $spouse_name = ($marriage['citizen1_id'] === $citizen['id']) 
                            ? $marriage['citizen2_name'] 
                            : $marriage['citizen1_name'];
                    ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-title">
                                <?php echo $spouse_name; ?>
                                <?php if ($is_active): ?>
                                    <span class="badge badge-romance">Активный</span>
                                <?php endif; ?>
                            </div>
                            <div class="item-meta">
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> <?php echo date('d.m.Y', strtotime($marriage['marriage_date'])); ?></span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo $marriage['marriage_place']; ?></span>
                                <?php if ($marriage['status'] === 'divorced'): ?>
                                    <span class="badge badge-divorce">Развод: <?php echo date('d.m.Y', strtotime($marriage['divorce_date'])); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="item-actions">
                            <a href="?action=view_marriage&marriage_id=<?php echo $marriage['id']; ?>" class="btn btn-outline btn-sm">Подробнее</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($stats['legal_entities'])): ?>
                <h3 style="margin: 32px 0 16px; color: #1a4d8c;">Владеет юридическими лицами</h3>
                <div class="list-container">
                    <?php foreach ($stats['legal_entities'] as $entity): ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-title"><?php echo $entity['name']; ?></div>
                            <div class="item-meta">
                                <span>ID: <?php echo $entity['id']; ?></span>
                                <span>Капитал: <?php echo $entity['capital']; ?></span>
                            </div>
                        </div>
                        <div class="item-actions">
                            <a href="legal_entities.php?action=view&id=<?php echo $entity['id']; ?>" class="btn btn-outline btn-sm" target="_blank">Просмотр</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($stats['properties'])): ?>
                <h3 style="margin: 32px 0 16px; color: #1a4d8c;">Владеет недвижимостью</h3>
                <div class="list-container">
                    <?php foreach ($stats['properties'] as $property): ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-title"><?php echo $property['name'] ?? 'Без названия'; ?></div>
                            <div class="item-meta">
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo $property['address'] ?? 'Адрес не указан'; ?></span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M14.5 8.5c-.7-.9-1.6-1.3-2.6-1.3-1.6 0-2.7.9-2.7 2.1 0 2.9 5.8 1.5 5.8 4.6 0 1.4-1.3 2.4-3.1 2.4-1.2 0-2.3-.5-3-1.5"/><path d="M12 5.5v13"/></svg> <?php echo number_format($property['total_cost'] ?? 0, 0, '', ' '); ?> чякө</span>
                            </div>
                        </div>
                        <div class="item-actions">
                            <a href="properties.php?action=view_property&property_id=<?php echo $property['id']; ?>" class="btn btn-outline btn-sm" target="_blank">Просмотр</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php
                if (file_exists('banking.php') && file_exists('banking/accounts')) {
                    $banking_accounts = [];
                    foreach (glob("banking/accounts/*.json") as $file) {
                        $account = json_decode(file_get_contents($file), true);
                        if ($account['owner_type'] === 'citizen' && $account['owner_id'] === $citizen['id']) {
                            $banking_accounts[] = $account;
                        }
                    }
                    if (!empty($banking_accounts)):
                ?>
                <h3 style="margin: 32px 0 16px; color: #1a4d8c;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-9"/><path d="M9.5 21v-9"/><path d="M14.5 21v-9"/><path d="M19 21v-9"/><path d="M3 12h18"/><path d="M4 12 12 5l8 7"/><path d="M12 3v2"/></svg> Банковские счета</h3>
                <div class="list-container">
                    <?php foreach ($banking_accounts as $account): ?>
                    <div class="list-item">
                        <div class="item-info">
                            <div class="item-title">Счет <?php echo $account['account_number']; ?></div>
                            <div class="item-meta">
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M14.5 8.5c-.7-.9-1.6-1.3-2.6-1.3-1.6 0-2.7.9-2.7 2.1 0 2.9 5.8 1.5 5.8 4.6 0 1.4-1.3 2.4-3.1 2.4-1.2 0-2.3-.5-3-1.5"/><path d="M12 5.5v13"/></svg> <?php echo number_format($account['balance'], 0, '', ' '); ?> <?php echo $account['currency']; ?></span>
                                <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21v-9"/><path d="M9.5 21v-9"/><path d="M14.5 21v-9"/><path d="M19 21v-9"/><path d="M3 12h18"/><path d="M4 12 12 5l8 7"/><path d="M12 3v2"/></svg> <?php echo $account['bank_name']; ?></span>
                                <span class="badge <?php echo $account['status'] === 'active' ? 'badge-success' : 'badge-warning'; ?>">
                                    <?php echo $account['status']; ?>
                                </span>
                            </div>
                        </div>
                        <div class="item-actions">
                            <a href="banking.php?action=view_account&account=<?php echo urlencode($account['account_number']); ?>" class="btn btn-outline btn-sm" target="_blank">Просмотр</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php 
                    endif;
                }
                ?>
            </div>
            <?php else: ?>
                <div class="alert alert-danger"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Гражданин не найден.</div>
            <?php endif; ?>

        <?php elseif ($action === 'register'): ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Регистрация нового гражданина</div>
                <form action="?action=register" method="post">
                    <div class="form-group">
                        <label class="form-label">Имя</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Фамилия</label>
                        <input type="text" name="surname" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Дата рождения</label>
                        <input type="date" name="birthdate" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Место рождения</label>
                        <input type="text" name="birthplace" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Национальность</label>
                        <input type="text" name="nationality" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Место жительства</label>
                        <input type="text" name="residence" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Номер телефона</label>
                        <input type="tel" name="phone" class="form-control" 
                               placeholder="+37 (00) 000-00-0"
                               maxlength="18"
                               title="Формат: +37 (00) 000-00-0">
                        <small style="color: #64748b;">Пример: +37 (00) 000-00-0. Вводите только цифры, форматирование автоматическое</small>
                    </div>
                    <button type="submit" class="btn-submit">Зарегистрировать гражданина</button>
                </form>
            </div>

        <?php elseif ($action === 'marriage_register'): ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> Регистрация брачного союза</div>
                <form action="?action=register_marriage" method="post">
                    <div class="form-group">
                        <label class="form-label">Первый супруг</label>
                        <select name="citizen1_id" class="form-control" required>
                            <option value="">Выберите гражданина</option>
                            <?php foreach ($citizens as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo (isset($_GET['citizen1']) && $_GET['citizen1'] == $c['id']) ? 'selected' : ''; ?>>
                                <?php echo $c['name'] . ' ' . $c['surname'] . ' (ID: ' . $c['id'] . ')'; ?>
                                <?php if (!empty($c['current_marriage'])): ?> [В браке] <?php endif; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Второй супруг</label>
                        <select name="citizen2_id" class="form-control" required>
                            <option value="">Выберите гражданина</option>
                            <?php foreach ($citizens as $c): ?>
                            <option value="<?php echo $c['id']; ?>" <?php echo (isset($_GET['citizen2']) && $_GET['citizen2'] == $c['id']) ? 'selected' : ''; ?>>
                                <?php echo $c['name'] . ' ' . $c['surname'] . ' (ID: ' . $c['id'] . ')'; ?>
                                <?php if (!empty($c['current_marriage'])): ?> [В браке] <?php endif; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Дата бракосочетания</label>
                        <input type="date" name="marriage_date" class="form-control" required 
                               value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Место регистрации брака</label>
                        <input type="text" name="marriage_place" class="form-control" required
                               placeholder="Например: Дворец бракосочетания, г. Столица">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Тип брака</label>
                        <select name="marriage_type" class="form-control">
                            <option value="civil">Гражданский</option>
                            <option value="religious">Религиозный</option>
                            <option value="traditional">Традиционный</option>
                            <option value="diplomatic">Дипломатический</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn-romance-submit"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> Зарегистрировать брак</button>
                </form>
            </div>

            <div class="form-container" style="margin-top: 20px;">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5S4 15 4 9.5A4.5 4.5 0 0 1 12 6.5a4.5 4.5 0 0 1 8 3c0 5.5-8 11-8 11.5z" transform="translate(0 -0.5)"/><path d="m13 6-3 5 4 2-3 5"/></svg> Регистрация развода</div>
                <form action="?action=register_divorce" method="post">
                    <div class="form-group">
                        <label class="form-label">ID брака</label>
                        <input type="text" name="marriage_id" class="form-control" required
                               placeholder="Например: M-2025-0001">
                        <small style="color: #64748b;">Введите ID брака для расторжения</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Дата развода</label>
                        <input type="date" name="divorce_date" class="form-control" required
                               value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Причина развода (необязательно)</label>
                        <input type="text" name="divorce_reason" class="form-control"
                               placeholder="Например: Взаимное согласие">
                    </div>
                    
                    <button type="submit" class="btn-warning" style="padding: 14px 28px; border: none; border-radius: 12px; font-weight: 600; cursor: pointer;"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5S4 15 4 9.5A4.5 4.5 0 0 1 12 6.5a4.5 4.5 0 0 1 8 3c0 5.5-8 11-8 11.5z" transform="translate(0 -0.5)"/><path d="m13 6-3 5 4 2-3 5"/></svg> Зарегистрировать развод</button>
                </form>
            </div>

        <?php elseif ($action === 'view_marriage' && isset($_GET['marriage_id'])): ?>
            <?php 
            $marriage = getMarriageInfo(sanitizeInput($_GET['marriage_id']));
            if ($marriage): 
                $citizen1 = viewCitizen($marriage['citizen1_id']);
                $citizen2 = viewCitizen($marriage['citizen2_id']);
            ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> Карточка брака · ID <?php echo $marriage['id']; ?></div>
                
                <?php if ($marriage['status'] === 'active'): ?>
                <div class="marriage-banner">
                    <div class="marriage-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><circle cx="16.5" cy="9.5" r="3"/><path d="M2.5 21v-1a5.5 5.5 0 0 1 5.5-5.5h2a5.5 5.5 0 0 1 5.5 5.5v1"/><path d="M15.5 16.5a5 5 0 0 1 6 4.5"/></svg></div>
                    <div class="couple-names"><?php echo $marriage['citizen1_name']; ?><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5S4 15 4 9.5A4.5 4.5 0 0 1 12 6.5a4.5 4.5 0 0 1 8 3c0 5.5-8 11-8 11.5z" transform="translate(0 -0.5)"/></svg> <?php echo $marriage['citizen2_name']; ?></div>
                    <div class="marriage-date"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg> <?php echo date('d.m.Y', strtotime($marriage['marriage_date'])); ?> · <?php echo $marriage['marriage_place']; ?></div>
                </div>
                <?php else: ?>
                <div class="divorce-banner">
                    <div class="marriage-icon"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5S4 15 4 9.5A4.5 4.5 0 0 1 12 6.5a4.5 4.5 0 0 1 8 3c0 5.5-8 11-8 11.5z" transform="translate(0 -0.5)"/><path d="m13 6-3 5 4 2-3 5"/></svg></div>
                    <div class="couple-names" style="color: #b91c1c;"><?php echo $marriage['citizen1_name']; ?><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> <?php echo $marriage['citizen2_name']; ?></div>
                    <div class="marriage-date">Брак расторгнут: <?php echo date('d.m.Y', strtotime($marriage['divorce_date'])); ?></div>
                    <?php if (!empty($marriage['divorce_reason'])): ?>
                    <div style="margin-top: 8px; color: #666;">Причина: <?php echo $marriage['divorce_reason']; ?></div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin: 32px 0;">
                    <div style="background: #f8fafc; padding: 24px; border-radius: 16px; text-align: center;">
                        <div style="margin-bottom: 8px; color: #94a3b8;"><svg class="ico" style="width: 48px; height: 48px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg></div>
                        <div style="font-size: 20px; font-weight: 700;"><?php echo $marriage['citizen1_name']; ?></div>
                        <div style="color: #64748b; margin: 8px 0;">ID: <?php echo $marriage['citizen1_id']; ?></div>
                        <?php if ($citizen1): ?>
                        <a href="?action=view_citizen&citizen_id=<?php echo $marriage['citizen1_id']; ?>" class="btn btn-outline btn-sm">Профиль</a>
                        <?php endif; ?>
                    </div>
                    
                    <div style="background: #f8fafc; padding: 24px; border-radius: 16px; text-align: center;">
                        <div style="margin-bottom: 8px; color: #94a3b8;"><svg class="ico" style="width: 48px; height: 48px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg></div>
                        <div style="font-size: 20px; font-weight: 700;"><?php echo $marriage['citizen2_name']; ?></div>
                        <div style="color: #64748b; margin: 8px 0;">ID: <?php echo $marriage['citizen2_id']; ?></div>
                        <?php if ($citizen2): ?>
                        <a href="?action=view_citizen&citizen_id=<?php echo $marriage['citizen2_id']; ?>" class="btn btn-outline btn-sm">Профиль</a>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px;">
                    <div>
                        <strong>Свидетельство о браке:</strong><br>
                        <span class="badge badge-info"><?php echo $marriage['marriage_certificate']; ?></span>
                    </div>
                    <div>
                        <strong>Тип брака:</strong><br>
                        <span class="badge"><?php echo $marriage['marriage_type']; ?></span>
                    </div>
                    <div>
                        <strong>Режим имущества:</strong><br>
                        <span class="badge"><?php echo $marriage['property_share'] === 'community' ? 'Общая совместная' : 'Раздельная'; ?></span>
                    </div>
                    <div>
                        <strong>Статус:</strong><br>
                        <?php if ($marriage['status'] === 'active'): ?>
                            <span class="badge badge-success">Активен</span>
                        <?php else: ?>
                            <span class="badge badge-divorce">Расторгнут</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div style="margin-top: 32px; text-align: center;">
                    <?php if ($marriage['status'] === 'active'): ?>
                    <form action="?action=register_divorce" method="post" style="display: inline-block;">
                        <input type="hidden" name="marriage_id" value="<?php echo $marriage['id']; ?>">
                        <input type="hidden" name="divorce_date" value="<?php echo date('Y-m-d'); ?>">
                        <button type="submit" class="btn-warning" style="padding: 12px 24px; border: none; border-radius: 12px; font-weight: 600; cursor: pointer;" 
                                onclick="return confirm('Вы уверены, что хотите зарегистрировать развод?')"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5S4 15 4 9.5A4.5 4.5 0 0 1 12 6.5a4.5 4.5 0 0 1 8 3c0 5.5-8 11-8 11.5z" transform="translate(0 -0.5)"/><path d="m13 6-3 5 4 2-3 5"/></svg> Зарегистрировать развод
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
                <div class="alert alert-danger"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg> Брак не найден</div>
            <?php endif; ?>

        <?php elseif ($action === 'list_citizens'): ?>
            <div class="section-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9z"/><path d="M15 4.5h2a2 2 0 0 1 2 2V20a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6.5a2 2 0 0 1 2-2h2"/><path d="M9 11.5h6"/><path d="M9 15.5h6"/></svg> Список всех граждан</div>
            <div class="list-container">
                <div class="list-header">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span>Всего граждан: <?php echo count($citizens); ?></span>
                        <a href="?action=register" class="btn btn-primary btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg> Добавить</a>
                    </div>
                </div>
                <?php foreach ($citizens as $citizen): ?>
                <div class="list-item">
                    <div class="item-info">
                        <div class="item-title">
                            <?php echo $citizen['name'] . ' ' . $citizen['surname']; ?>
                        </div>
                        <div class="item-meta">
                            <span>ID: <?php echo $citizen['id']; ?></span>
                            <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo $citizen['residence']; ?></span>
                            <?php if (!empty($citizen['phone'])): ?>
                                <span class="badge badge-info"><?php echo $citizen['phone']; ?></span>
                            <?php endif; ?>
                            <?php if (!empty($citizen['work_experience'])): ?>
                                <span class="badge badge-work"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> <?php echo count($citizen['work_experience']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($citizen['current_marriage'])): ?>
                                <span class="badge badge-romance"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg></span>
                            <?php endif; ?>
                            <?php if (!empty($citizen['awards'])): ?>
                                <span class="badge badge-award"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> <?php echo count($citizen['awards']); ?></span>
                                <span class="mini-award-icons">
                                    <?php 
                                    $display_count = min(3, count($citizen['awards']));
                                    for ($i = 0; $i < $display_count; $i++):
                                        $award = $citizen['awards'][$i];
                                        $award_info = getAwardInfo($award['award_id']);
                                    ?>
                                    <span class="mini-award-icon" title="<?php echo $award['award_name'] . ' (' . date('d.m.Y', strtotime($award['date'])) . ')'; ?>">
                                        <?php if ($award_info && !empty($award_info['icon']) && file_exists($award_info['icon'])): ?>
                                            <img src="<?php echo $award_info['icon']; ?>" alt="<?php echo $award['award_name']; ?>">
                                        <?php else: ?>
                                            <?php 
                                            $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg>';
                                            if (($award['award_type'] ?? '') === 'order') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg>';
                                            else if (($award['award_type'] ?? '') === 'honorary_title') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11a2 2 0 0 1 2 2v12a2 2 0 0 0 2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 0-2-2h1z" transform="translate(1 0)"/><path d="M9 8h6"/><path d="M9 12h6"/></svg>';
                                            else if (($award['award_type'] ?? '') === 'certificate') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6"/><path d="M9 17h6"/></svg>';
                                            echo $type_icon;
                                            ?>
                                        <?php endif; ?>
                                    </span>
                                    <?php endfor; ?>
                                    <?php if (count($citizen['awards']) > 3): ?>
                                        <span style="font-size: 11px; color: #64748b;">+<?php echo count($citizen['awards']) - 3; ?></span>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="item-actions">
                        <a href="?action=view_citizen&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-primary btn-sm">Подробнее</a>
                        <a href="?action=add_work_experience_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-work btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> +Стаж</a>
                        <a href="?action=award_citizen_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-award btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> +Награда</a>
                        <a href="?action=edit_citizen&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-outline btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

        <?php elseif ($action === 'search_citizen'): ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/></svg> Поиск граждан</div>
                <form action="" method="get">
                    <input type="hidden" name="action" value="search_citizen">
                    <div class="form-group">
                        <label class="form-label">Имя</label>
                        <input type="text" name="name" class="form-control" value="<?php echo $_GET['name'] ?? ''; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Фамилия</label>
                        <input type="text" name="surname" class="form-control" value="<?php echo $_GET['surname'] ?? ''; ?>">
                    </div>
                    <button type="submit" class="btn-submit">Искать</button>
                </form>
            </div>

            <?php if (isset($_GET['name']) || isset($_GET['surname'])): ?>
                <?php 
                $name = sanitizeInput($_GET['name'] ?? '');
                $surname = sanitizeInput($_GET['surname'] ?? '');
                $results = searchCitizen($name, $surname);
                ?>
                <div class="list-container" style="margin-top: 20px;">
                    <div class="list-header">Результаты поиска (<?php echo count($results); ?>)</div>
                    <?php if ($results): ?>
                        <?php foreach ($results as $citizen): ?>
                        <div class="list-item">
                            <div class="item-info">
                                <div class="item-title">
                                    <?php echo $citizen['name'] . ' ' . $citizen['surname']; ?>
                                </div>
                                <div class="item-meta">
                                    <span>ID: <?php echo $citizen['id']; ?></span>
                                    <span><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg> <?php echo $citizen['residence']; ?></span>
                                    <?php if (!empty($citizen['phone'])): ?>
                                        <span class="badge badge-info"><?php echo $citizen['phone']; ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($citizen['current_marriage'])): ?>
                                        <span class="badge badge-romance"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14" r="6"/><path d="M9 5.5 12 3l3 2.5L12 8.5z"/></svg></span>
                                    <?php endif; ?>
                                    <?php if (!empty($citizen['awards'])): ?>
                                        <span class="badge badge-award"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> <?php echo count($citizen['awards']); ?></span>
                                        <span class="mini-award-icons">
                                            <?php 
                                            $display_count = min(3, count($citizen['awards']));
                                            for ($i = 0; $i < $display_count; $i++):
                                                $award = $citizen['awards'][$i];
                                                $award_info = getAwardInfo($award['award_id']);
                                            ?>
                                            <span class="mini-award-icon" title="<?php echo $award['award_name'] . ' (' . date('d.m.Y', strtotime($award['date'])) . ')'; ?>">
                                                <?php if ($award_info && !empty($award_info['icon']) && file_exists($award_info['icon'])): ?>
                                                    <img src="<?php echo $award_info['icon']; ?>" alt="<?php echo $award['award_name']; ?>">
                                                <?php else: ?>
                                                    <?php 
                                                    $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg>';
                                                    if (($award['award_type'] ?? '') === 'order') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10z"/><path d="m8.5 14-2 8 5.5-3 5.5 3-2-8"/><path d="m12 7 .8 1.7 1.8.3-1.3 1.3.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.3 1.8-.3z"/></svg>';
                                                    else if (($award['award_type'] ?? '') === 'honorary_title') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11a2 2 0 0 1 2 2v12a2 2 0 0 0 2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 0-2-2h1z" transform="translate(1 0)"/><path d="M9 8h6"/><path d="M9 12h6"/></svg>';
                                                    else if (($award['award_type'] ?? '') === 'certificate') $type_icon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6"/><path d="M9 17h6"/></svg>';
                                                    echo $type_icon;
                                                    ?>
                                                <?php endif; ?>
                                            </span>
                                            <?php endfor; ?>
                                            <?php if (count($citizen['awards']) > 3): ?>
                                                <span style="font-size: 11px; color: #64748b;">+<?php echo count($citizen['awards']) - 3; ?></span>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="item-actions">
                                <a href="?action=view_citizen&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-outline btn-sm">Просмотр</a>
                                <a href="?action=add_work_experience_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-work btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/><path d="M3 12.5h18"/><path d="M11 12.5h2v2h-2z"/></svg> +Стаж</a>
                                <a href="?action=award_citizen_form&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-award btn-sm"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="14.5" r="5.5"/><path d="M8.5 9.5 6 2h12l-2.5 7.5"/><path d="m12 12 .9 1.9 2.1.3-1.5 1.5.3 2.1-1.8-1-1.8 1 .3-2.1L9 14.2l2.1-.3z"/></svg> +Награда</a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="list-item">Ничего не найдено.</div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($action === 'edit_citizen' && isset($_GET['citizen_id'])): ?>
            <?php 
            $citizen = viewCitizen(sanitizeInput($_GET['citizen_id']));
            if ($citizen): 
            ?>
            <div class="form-container">
                <div class="form-title"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg> Редактирование гражданина</div>
                <form action="?action=edit_citizen" method="post">
                    <input type="hidden" name="id" value="<?php echo $citizen['id']; ?>">
                    <div class="form-group">
                        <label class="form-label">Имя</label>
                        <input type="text" name="name" class="form-control" value="<?php echo $citizen['name']; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Фамилия</label>
                        <input type="text" name="surname" class="form-control" value="<?php echo $citizen['surname']; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Дата рождения</label>
                        <input type="date" name="birthdate" class="form-control" value="<?php echo $citizen['birthdate']; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Место рождения</label>
                        <input type="text" name="birthplace" class="form-control" value="<?php echo $citizen['birthplace']; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Национальность</label>
                        <input type="text" name="nationality" class="form-control" value="<?php echo $citizen['nationality']; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Место жительства</label>
                        <input type="text" name="residence" class="form-control" value="<?php echo $citizen['residence']; ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Номер телефона</label>
                        <input type="tel" name="phone" class="form-control" 
                               value="<?php echo $citizen['phone'] ?? ''; ?>"
                               placeholder="+37 (00) 000-00-0"
                               maxlength="18"
                               title="Формат: +37 (00) 000-00-0">
                        <small style="color: #64748b;">Пример: +37 (00) 000-00-0. Вводите только цифры, форматирование автоматическое</small>
                    </div>
                    <button type="submit" class="btn-submit">Сохранить изменения</button>
                    <a href="?action=view_citizen&citizen_id=<?php echo $citizen['id']; ?>" class="btn btn-outline" style="margin-left: 12px;">↩ Отмена</a>
                </form>
            </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (isset($message)): ?>
            <div class="alert alert-success"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo preg_match('/не найден|Неверный|ошибк|Ошибка|отказ|нельзя|недостаточно|некоррект/i', $message) ? '<path d="M18 6 6 18"/><path d="M6 6l12 12"/>' : '<path d="M20 6 9 17l-5-5"/>'; ?></svg><?php echo $message; ?></div>
        <?php endif; ?>

        <div class="footer">
            <div>© 2025 Citizen Registration System · Официальный портал</div>
            <div>Версия 4.0 · Полное управление наградами, трудовым стажем и контактами</div>
        </div>
    </div>

    <script>
    // Автоматическое форматирование номера телефона при вводе
    function formatPhoneNumberInput(input) {
        let cursorPos = input.selectionStart;
        let oldLength = input.value.length;
        
        let digits = input.value.replace(/\D/g, '');
        
        if (digits.length > 11) {
            digits = digits.slice(0, 11);
        }
        
        let formatted = '';
        
        if (digits.length > 0) {
            let countryCode = digits.slice(0, 2);
            formatted = '+' + countryCode;
            
            if (digits.length >= 2) {
                let areaCode = digits.slice(2, 4);
                if (areaCode.length > 0) {
                    formatted += ' (' + areaCode;
                    if (areaCode.length === 2) {
                        formatted += ')';
                    }
                }
                
                if (digits.length >= 4) {
                    let firstPart = digits.slice(4, 7);
                    if (firstPart.length > 0) {
                        formatted += ' ' + firstPart;
                        if (firstPart.length === 3) {
                            formatted += '-';
                        }
                    }
                    
                    if (digits.length >= 7) {
                        let secondPart = digits.slice(7, 9);
                        if (secondPart.length > 0) {
                            formatted += secondPart;
                            if (secondPart.length === 2) {
                                formatted += '-';
                            }
                        }
                        
                        if (digits.length >= 9) {
                            let thirdPart = digits.slice(9, 10);
                            formatted += thirdPart;
                        }
                    }
                }
            }
        }
        
        input.value = formatted;
        
        let newLength = input.value.length;
        let diff = newLength - oldLength;
        if (cursorPos + diff > 0) {
            input.setSelectionRange(cursorPos + diff, cursorPos + diff);
        }
    }
    
    document.addEventListener('DOMContentLoaded', function() {
        const phoneInputs = document.querySelectorAll('input[type="tel"]');
        phoneInputs.forEach(input => {
            input.addEventListener('input', function() {
                formatPhoneNumberInput(this);
            });
            
            input.addEventListener('blur', function() {
                formatPhoneNumberInput(this);
            });
            
            if (input.value) {
                formatPhoneNumberInput(input);
            }
        });
    });
    </script>
</body>
</html>