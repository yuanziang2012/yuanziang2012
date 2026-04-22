<?php
require_once(__DIR__ . '/../config.php');

session_start();

if (!isset($_SESSION['user_logged_in']) || !$_SESSION['user_logged_in']) {
    header('Location: login.php');
    exit;
}

$username = $_SESSION['username'];
$user_file = USERS_DIR . $username . '.json';

// 安全的文件读取函数
function safe_read_user_data($username) {
    $user_file = USERS_DIR . $username . '.json';
    if (!file_exists($user_file)) {
        return null;
    }
    
    $content = file_get_contents($user_file);
    if ($content === false) {
        return null;
    }
    
    return json_decode($content, true);
}

function safe_write_user_data($username, $data) {
    $user_file = USERS_DIR . $username . '.json';
    return file_put_contents($user_file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

$user_data = safe_read_user_data($username);
if ($user_data === null) {
    session_destroy();
    die('用户不存在或数据损坏');
}

// 检查账号是否过期
if ($user_data['expire_time'] > 0 && time() > $user_data['expire_time']) {
    session_destroy();
    die('您的账号已过期');
}

// 二级密码验证检查
$second_password_verified = false;
if (isset($user_data['second_password'])) {
    // 检查session中是否已验证二级密码
    if (!isset($_SESSION['second_password_verified']) || $_SESSION['second_password_verified'] !== true) {
        // 显示二级密码验证页面
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_second_password'])) {
            $input_password = trim($_POST['second_password'] ?? '');
            if (password_verify($input_password, $user_data['second_password'])) {
                $_SESSION['second_password_verified'] = true;
                $_SESSION['second_password_verify_time'] = time();
                $second_password_verified = true;
                header('Location: ' . $_SERVER['PHP_SELF']);
                exit;
            } else {
                $verify_error = '二级密码错误';
            }
        }
        
        // 显示验证页面
        ?>
        <!DOCTYPE html>
        <html lang="zh-CN">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>二级密码验证</title>
            <style>
                body { font-family: Arial, sans-serif; background: #f5f5f5; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
                .verify-container { background: white; padding: 40px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); width: 320px; text-align: center; }
                .form-group { margin-bottom: 20px; }
                label { display: block; margin-bottom: 8px; color: #333; font-weight: bold; }
                input[type="password"] { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; font-size: 14px; }
                button { width: 100%; padding: 12px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
                button:hover { background: #0056b3; }
                .error { color: #dc3545; margin-top: 10px; text-align: center; font-size: 14px; }
                h2 { text-align: center; margin-bottom: 30px; color: #333; }
                .info { background: #e7f3ff; padding: 10px; border-radius: 4px; margin-bottom: 20px; font-size: 14px; color: #0066cc; }
            </style>
        </head>
        <body>
            <div class="verify-container">
                <h2>二级密码验证</h2>
                <div class="info">
                    🔒 为了保障您的账户安全，请验证二级密码
                </div>
                <form method="POST">
                    <div class="form-group">
                        <label>请输入二级密码:</label>
                        <input type="password" name="second_password" required autofocus>
                    </div>
                    <button type="submit" name="verify_second_password">验证</button>
                    <?php if (isset($verify_error)): ?>
                        <div class="error"><?php echo htmlspecialchars($verify_error); ?></div>
                    <?php endif; ?>
                </form>
            </div>
        </body>
        </html>
        <?php
        exit;
    } else {
        // 检查验证是否过期（30分钟）
        if (time() - $_SESSION['second_password_verify_time'] > 1800) {
            unset($_SESSION['second_password_verified']);
            unset($_SESSION['second_password_verify_time']);
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
        $second_password_verified = true;
    }
}

// 检查敏感操作是否需要二级密码验证
function check_sensitive_operation($user_data) {
    if (isset($user_data['second_password'])) {
        if (!isset($_SESSION['second_password_verified']) || $_SESSION['second_password_verified'] !== true) {
            return false;
        }
    }
    return true;
}

// 处理需要二级密码验证的操作
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!check_sensitive_operation($user_data)) {
        $_SESSION['message'] = "请先验证二级密码";
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    
    if ($_POST['action'] === 'delete_all_categories') {
        $user_data['data'] = [];
        if (safe_write_user_data($username, $user_data)) {
            $_SESSION['message'] = "成功删除全部分类数据";
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    }
    
    if ($_POST['action'] === 'delete_selected') {
        $deleted_count = 0;
        if (isset($_POST['selected_items']) && is_array($_POST['selected_items'])) {
            $new_data = [];
            foreach ($user_data['data'] as $item) {
                if (!in_array($item['content'], $_POST['selected_items'])) {
                    $new_data[] = $item;
                } else {
                    $deleted_count++;
                }
            }
            $user_data['data'] = $new_data;
            safe_write_user_data($username, $user_data);
            
            $_SESSION['message'] = "成功删除 {$deleted_count} 条数据";
            header('Location: ' . $_SERVER['PHP_SELF'] . '?page=' . $current_page . '&category=' . $current_category);
            exit;
        }
    }
}

// 处理资源管理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resource_action'])) {
    if (!check_sensitive_operation($user_data)) {
        $_SESSION['message'] = "请先验证二级密码";
        header('Location: ' . $_SERVER['PHP_SELF'] . '#resources');
        exit;
    }
    
    if ($_POST['resource_action'] === 'add_resource') {
        $icon = trim($_POST['resource_icon'] ?? '');
        $name = trim($_POST['resource_name'] ?? '');
        $description = trim($_POST['resource_description'] ?? '');
        $url = trim($_POST['resource_url'] ?? '');
        
        if (!empty($icon) && !empty($name) && !empty($url)) {
            if (!isset($user_data['resources'])) {
                $user_data['resources'] = [];
            }
            
            $user_data['resources'][] = [
                'icon' => $icon,
                'name' => $name,
                'description' => $description,
                'url' => $url,
                'timestamp' => time()
            ];
            
            if (safe_write_user_data($username, $user_data)) {
                $_SESSION['message'] = "资源添加成功";
                header('Location: ' . $_SERVER['PHP_SELF'] . '#resources');
                exit;
            }
        }
    }
    
    if ($_POST['resource_action'] === 'edit_resource') {
        $index = intval($_POST['resource_index'] ?? -1);
        $icon = trim($_POST['resource_icon'] ?? '');
        $name = trim($_POST['resource_name'] ?? '');
        $description = trim($_POST['resource_description'] ?? '');
        $url = trim($_POST['resource_url'] ?? '');
        
        if ($index >= 0 && isset($user_data['resources'][$index]) && !empty($icon) && !empty($name) && !empty($url)) {
            $user_data['resources'][$index] = [
                'icon' => $icon,
                'name' => $name,
                'description' => $description,
                'url' => $url,
                'timestamp' => time()
            ];
            
            if (safe_write_user_data($username, $user_data)) {
                $_SESSION['message'] = "资源编辑成功";
                header('Location: ' . $_SERVER['PHP_SELF'] . '#resources');
                exit;
            }
        }
    }
    
    if ($_POST['resource_action'] === 'delete_resource') {
        $index = intval($_POST['resource_index'] ?? -1);
        if ($index >= 0 && isset($user_data['resources'][$index])) {
            array_splice($user_data['resources'], $index, 1);
            safe_write_user_data($username, $user_data);
            $_SESSION['message'] = "资源删除成功";
            header('Location: ' . $_SERVER['PHP_SELF'] . '#resources');
            exit;
        }
    }
}

// 处理IP黑名单管理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ip_action'])) {
    if (!check_sensitive_operation($user_data)) {
        $_SESSION['message'] = "请先验证二级密码";
        header('Location: ' . $_SERVER['PHP_SELF'] . '#ip-management');
        exit;
    }
    
    if ($_POST['ip_action'] === 'add_blacklist') {
        $ip = trim($_POST['ip_address'] ?? '');
        
        if (!empty($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
            if (!isset($user_data['ip_blacklist'])) {
                $user_data['ip_blacklist'] = [];
            }
            
            if (!in_array($ip, $user_data['ip_blacklist'])) {
                $user_data['ip_blacklist'][] = $ip;
                
                if (safe_write_user_data($username, $user_data)) {
                    $_SESSION['message'] = "IP {$ip} 已添加到黑名单";
                    header('Location: ' . $_SERVER['PHP_SELF'] . '#ip-management');
                    exit;
                }
            } else {
                $_SESSION['message'] = "IP {$ip} 已在黑名单中";
                header('Location: ' . $_SERVER['PHP_SELF'] . '#ip-management');
                exit;
            }
        } else {
            $_SESSION['message'] = "请输入有效的IP地址";
            header('Location: ' . $_SERVER['PHP_SELF'] . '#ip-management');
            exit;
        }
    }
    
    if ($_POST['ip_action'] === 'remove_blacklist') {
        $ip = trim($_POST['ip_address'] ?? '');
        
        if (!empty($ip) && isset($user_data['ip_blacklist']) && is_array($user_data['ip_blacklist'])) {
            $key = array_search($ip, $user_data['ip_blacklist']);
            if ($key !== false) {
                array_splice($user_data['ip_blacklist'], $key, 1);
                safe_write_user_data($username, $user_data);
                $_SESSION['message'] = "IP {$ip} 已从黑名单移除";
                header('Location: ' . $_SERVER['PHP_SELF'] . '#ip-management');
                exit;
            }
        }
    }
    
    if ($_POST['ip_action'] === 'clear_blacklist') {
        if (isset($user_data['ip_blacklist'])) {
            $user_data['ip_blacklist'] = [];
            safe_write_user_data($username, $user_data);
            $_SESSION['message'] = "黑名单已清空";
            header('Location: ' . $_SERVER['PHP_SELF'] . '#ip-management');
            exit;
        }
    }
}

// 处理二级密码设置
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['second_password_action'])) {
    // 设置或移除二级密码也需要验证（如果已设置）
    if (isset($user_data['second_password']) && !check_sensitive_operation($user_data)) {
        $_SESSION['message'] = "请先验证二级密码";
        header('Location: ' . $_SERVER['PHP_SELF'] . '#second-password');
        exit;
    }
    
    if ($_POST['second_password_action'] === 'set_second_password') {
        $new_second_password = trim($_POST['new_second_password'] ?? '');
        $confirm_second_password = trim($_POST['confirm_second_password'] ?? '');
        
        if (!empty($new_second_password)) {
            if ($new_second_password === $confirm_second_password) {
                if (strlen($new_second_password) >= 4) {
                    $user_data['second_password'] = password_hash($new_second_password, PASSWORD_DEFAULT);
                    $user_data['second_password_set_time'] = time();
                    
                    if (safe_write_user_data($username, $user_data)) {
                        $_SESSION['message'] = "二级密码设置成功";
                        // 清除验证状态，需要重新验证
                        unset($_SESSION['second_password_verified']);
                        unset($_SESSION['second_password_verify_time']);
                        header('Location: ' . $_SERVER['PHP_SELF'] . '#second-password');
                        exit;
                    }
                } else {
                    $_SESSION['message'] = "二级密码长度至少4位";
                    header('Location: ' . $_SERVER['PHP_SELF'] . '#second-password');
                    exit;
                }
            } else {
                $_SESSION['message'] = "两次输入的密码不一致";
                header('Location: ' . $_SERVER['PHP_SELF'] . '#second-password');
                exit;
            }
        } else {
            $_SESSION['message'] = "请输入新密码";
            header('Location: ' . $_SERVER['PHP_SELF'] . '#second-password');
            exit;
        }
    }
    
    if ($_POST['second_password_action'] === 'remove_second_password') {
        if (isset($user_data['second_password'])) {
            unset($user_data['second_password']);
            unset($user_data['second_password_set_time']);
            
            if (safe_write_user_data($username, $user_data)) {
                $_SESSION['message'] = "二级密码已移除";
                // 清除验证状态
                unset($_SESSION['second_password_verified']);
                unset($_SESSION['second_password_verify_time']);
                header('Location: ' . $_SERVER['PHP_SELF'] . '#second-password');
                exit;
            }
        }
    }
}

// 每页显示条数
$per_page = 30;
$current_page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$current_category = isset($_GET['category']) ? $_GET['category'] : 'all';

// 处理导出请求 - 需要二级密码验证
if (isset($_GET['export'])) {
    if (!check_sensitive_operation($user_data)) {
        $_SESSION['message'] = "请先验证二级密码";
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    
    $export_category = isset($_GET['cat']) ? $_GET['cat'] : 'all';
    header('Content-Type: text/plain');
    header('Content-Disposition: attachment; filename="' . $username . '_data.txt"');
    
    $current_time = time();
    $export_content = "";
    
    $unique_contents = [];
    $recent_data = [];
    
    foreach ($user_data['data'] as $item) {
        if ($current_time - $item['timestamp'] <= DATA_MAX_DAYS * 24 * 60 * 60) {
            if ($export_category != 'all' && $item['category_key'] != $export_category) {
                continue;
            }
            
            $content_key = $item['category_key'] . '|' . $item['decoded_content'];
            if (!in_array($content_key, $unique_contents)) {
                $unique_contents[] = $content_key;
                $recent_data[] = [
                    'decoded_content' => $item['decoded_content'],
                    'timestamp' => $item['timestamp'],
                    'ip' => $item['ip'],
                    'original_content' => $item['content']
                ];
            }
        }
    }
    
    $recent_data = array_reverse($recent_data);
    
    foreach ($recent_data as $item) {
        $export_content .= date('Y-m-d H:i:s', $item['timestamp']) . " " . $item['decoded_content'] . "\n";
    }
    
    echo $export_content;
    exit;
}

// 初始化登录日志
if (!isset($user_data['login_logs']) || !is_array($user_data['login_logs'])) {
    $user_data['login_logs'] = [];
}

// 记录当前登录日志
$current_login_log = [
    'timestamp' => time(),
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
    'session_id' => session_id()
];

$current_session_logged = false;
foreach ($user_data['login_logs'] as $log) {
    if ($log['session_id'] === session_id()) {
        $current_session_logged = true;
        break;
    }
}

if (!$current_session_logged) {
    array_unshift($user_data['login_logs'], $current_login_log);
    
    if (count($user_data['login_logs']) > 50) {
        $user_data['login_logs'] = array_slice($user_data['login_logs'], 0, 50);
    }
    
    safe_write_user_data($username, $user_data);
}

// 获取用户的所有分类
$all_categories = $categories;
if (isset($user_data['custom_categories']) && is_array($user_data['custom_categories'])) {
    $all_categories = array_merge($all_categories, $user_data['custom_categories']);
}

$filter_category_key = md5('过滤器');
if (!isset($all_categories[$filter_category_key])) {
    $all_categories[$filter_category_key] = '过滤器';
}

// 只显示7天内且不重复的数据
$current_time = time();
$unique_contents = [];
$recent_data = [];
$category_counts = ['all' => 0];

foreach ($all_categories as $key => $name) {
    $category_counts[$key] = 0;
}

foreach ($user_data['data'] as $item) {
    if ($current_time - $item['timestamp'] <= DATA_MAX_DAYS * 24 * 60 * 60) {
        $content_key = $item['category_key'] . '|' . $item['content'];
        if (!in_array($content_key, $unique_contents)) {
            $unique_contents[] = $content_key;
            $recent_data[] = [
                'decoded_content' => $item['decoded_content'],
                'category_key' => $item['category_key'],
                'category_name' => $item['category_name'],
                'timestamp' => $item['timestamp'],
                'ip' => $item['ip'],
                'original_content' => $item['content']
            ];
            
            $category_counts['all']++;
            if (isset($category_counts[$item['category_key']])) {
                $category_counts[$item['category_key']]++;
            } else {
                $category_counts[$item['category_key']] = 1;
            }
        }
    }
}

$recent_data = array_reverse($recent_data);

if ($current_category != 'all') {
    $recent_data = array_filter($recent_data, function($item) use ($current_category) {
        return $item['category_key'] == $current_category;
    });
    $recent_data = array_values($recent_data);
}

$total_items = count($recent_data);
$total_pages = ceil($total_items / $per_page);
$current_page = min($current_page, $total_pages);
$start_index = ($current_page - 1) * $per_page;
$current_page_data = array_slice($recent_data, $start_index, $per_page);

$message = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>轻序云一键搭建后台 - <?php echo htmlspecialchars($username); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 2px solid #eee; }
        .user-info { color: #666; font-size: 16px; }
        .logout-btn { padding: 10px 20px; background: #dc3545; color: white; text-decoration: none; border-radius: 4px; font-size: 14px; }
        .logout-btn:hover { background: #c82333; }
        .data-stats { background: #e9ecef; padding: 15px; border-radius: 6px; margin-bottom: 25px; font-size: 14px; }
        .category-tabs { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .category-tab { padding: 8px 16px; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px; text-decoration: none; color: #495057; font-size: 14px; }
        .category-tab:hover { background: #e9ecef; }
        .category-tab.active { background: #007bff; color: white; border-color: #007bff; }
        .action-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 6px; flex-wrap: wrap; gap: 10px; }
        .action-buttons { display: flex; gap: 10px; }
        .export-btn { padding: 10px 20px; background: #28a745; color: white; text-decoration: none; border-radius: 4px; font-size: 14px; border: none; cursor: pointer; }
        .export-btn:hover { background: #218838; }
        .delete-btn { padding: 10px 20px; background: #dc3545; color: white; border: none; border-radius: 4px; font-size: 14px; cursor: pointer; }
        .delete-btn:hover { background: #c82333; }
        .copy-btn { padding: 10px 20px; background: #007bff; color: white; border: none; border-radius: 4px; font-size: 14px; cursor: pointer; }
        .copy-btn:hover { background: #0056b3; }
        .edit-btn { padding: 10px 20px; background: #ffc107; color: black; border: none; border-radius: 4px; font-size: 14px; cursor: pointer; }
        .edit-btn:hover { background: #e0a800; }
        .select-all { margin-right: 10px; }
        .data-item { display: flex; align-items: flex-start; border: 1px solid #e0e0e0; padding: 15px; margin-bottom: 10px; border-radius: 6px; background: #fafafa; transition: background-color 0.2s; }
        .data-item:hover { background: #f0f0f0; }
        .data-item.selected { background: #e3f2fd; border-color: #2196f3; }
        .item-checkbox { margin-right: 15px; margin-top: 3px; }
        .data-content { flex: 1; word-break: break-all; font-size: 14px; }
        .data-meta { color: #666; font-size: 12px; margin-top: 8px; }
        .item-actions { display: flex; gap: 5px; margin-left: 15px; }
        .item-copy-btn { padding: 6px 12px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 12px; white-space: nowrap; }
        .item-copy-btn:hover { background: #0056b3; }
        .item-copy-btn.copied { background: #28a745; }
        .pagination { display: flex; justify-content: center; align-items: center; margin: 30px 0; gap: 10px; }
        .page-btn { padding: 8px 16px; border: 1px solid #ddd; background: white; color: #333; text-decoration: none; border-radius: 4px; }
        .page-btn:hover { background: #f8f9fa; }
        .page-btn.active { background: #007bff; color: white; border-color: #007bff; }
        .page-info { margin: 0 15px; color: #666; }
        .empty-state { text-align: center; color: #666; padding: 60px 20px; font-size: 16px; }
        .time-remaining { color: #28a745; font-weight: bold; }
        .expired { color: #dc3545; font-weight: bold; }
        .message { padding: 10px 15px; margin-bottom: 20px; border-radius: 4px; background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        h1 { color: #333; }
        h2 { color: #444; margin-bottom: 0; }
        
        /* 资源导航样式 */
        .resources-section { margin-top: 40px; padding-top: 30px; border-top: 2px solid #eee; }
        .resource-form { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 25px; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group.full-width { grid-column: 1 / -1; }
        label { margin-bottom: 5px; font-weight: bold; color: #333; font-size: 14px; }
        input, textarea { padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
        textarea { resize: vertical; min-height: 60px; }
        .resource-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin-top: 20px; }
        .resource-card { background: white; border: 1px solid #e0e0e0; border-radius: 8px; padding: 20px; transition: transform 0.2s, box-shadow 0.2s; }
        .resource-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .resource-header { display: flex; align-items: center; margin-bottom: 10px; }
        .resource-icon { width: 40px; height: 40px; border-radius: 8px; margin-right: 12px; object-fit: cover; }
        .resource-title { font-size: 16px; font-weight: bold; color: #333; margin: 0; }
        .resource-description { color: #666; font-size: 14px; line-height: 1.4; margin-bottom: 15px; }
        .resource-link { display: inline-block; padding: 8px 16px; background: #007bff; color: white; text-decoration: none; border-radius: 4px; font-size: 14px; }
        .resource-link:hover { background: #0056b3; }
        .resource-actions { margin-top: 15px; display: flex; justify-content: flex-end; gap: 10px; }
        .danger-actions { display: flex; gap: 10px; margin-top: 20px; }
        .btn-danger { background: #dc3545; }
        .btn-danger:hover { background: #c82333; }
        .nav-tabs { display: flex; border-bottom: 2px solid #dee2e6; margin-bottom: 25px; }
        .nav-tab { padding: 12px 24px; background: none; border: none; border-bottom: 2px solid transparent; cursor: pointer; font-size: 16px; color: #666; }
        .nav-tab.active { border-bottom-color: #007bff; color: #007bff; font-weight: bold; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        
        /* IP黑名单样式 */
        .ip-management-section { margin-top: 40px; padding-top: 30px; border-top: 2px solid #eee; }
        .ip-form { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 25px; }
        .ip-list { margin-top: 20px; }
        .ip-item { display: flex; justify-content: space-between; align-items: center; padding: 12px 15px; border: 1px solid #e0e0e0; border-radius: 6px; margin-bottom: 10px; background: white; }
        .ip-address { font-family: monospace; font-weight: bold; color: #333; }
        .ip-actions { display: flex; gap: 10px; }
        .remove-ip-btn { padding: 6px 12px; background: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 12px; }
        .remove-ip-btn:hover { background: #c82333; }
        .clear-all-btn { background: #6c757d; }
        .clear-all-btn:hover { background: #5a6268; }
        
        /* 二级密码样式 */
        .second-password-section { margin-top: 40px; padding-top: 30px; border-top: 2px solid #eee; }
        .second-password-form { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 25px; }
        .second-password-status { padding: 15px; border-radius: 6px; margin-bottom: 20px; }
        .status-enabled { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .status-disabled { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .password-info { margin-top: 10px; font-size: 14px; color: #666; }
        
        /* 登录日志样式 */
        .login-logs-section { margin-top: 40px; padding-top: 30px; border-top: 2px solid #eee; }
        .login-logs-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .login-logs-table th, .login-logs-table td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        .login-logs-table th { background: #f8f9fa; font-weight: bold; color: #333; }
        .log-ip { font-family: monospace; }
        .log-user-agent { max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        
        /* 安全状态指示器 */
        .security-status { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; margin-left: 10px; }
        .security-verified { background: #d4edda; color: #155724; }
        .security-unverified { background: #fff3cd; color: #856404; }
        
        /* 编辑模态框样式 */
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); }
        .modal-content { background-color: white; margin: 10% auto; padding: 30px; border-radius: 8px; width: 500px; box-shadow: 0 4px 8px rgba(0,0,0,0.2); max-height: 80vh; overflow-y: auto; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .close { color: #aaa; font-size: 24px; font-weight: bold; cursor: pointer; }
        .close:hover { color: black; }
        .modal-form-group { margin-bottom: 20px; }
        /* 图片上传按钮样式 */
.upload-btn {
    background: #17a2b8 !important;
    padding: 8px 12px !important;
    font-size: 12px !important;
    white-space: nowrap;
}

.upload-btn:hover {
    background: #138496 !important;
}

.upload-btn:disabled {
    background: #6c757d !important;
    cursor: not-allowed;
}

.upload-container {
    display: flex;
    gap: 10px;
    align-items: center;
}

.upload-container input[type="url"] {
    flex: 1;
}
/* 上传进度条样式 */
.upload-progress {
    width: 100%;
    height: 4px;
    background: #e9ecef;
    border-radius: 2px;
    margin-top: 8px;
    overflow: hidden;
    display: none;
}

.upload-progress-bar {
    height: 100%;
    background: linear-gradient(90deg, #17a2b8, #20c997);
    border-radius: 2px;
    width: 0%;
    transition: width 0.3s ease;
}

.upload-status {
    font-size: 12px;
    color: #666;
    margin-top: 5px;
    text-align: center;
    display: none;
}
    </style>
</head>
<body>

    <div class="container">
        <div class="header">
            <h1>用户后台管理系统<div class="user-info">
                欢迎，<strong><?php echo htmlspecialchars($username); ?></strong>
                <?php if (isset($user_data['second_password'])): ?>
                    <?php if ($second_password_verified): ?>
                        <span class="security-status security-verified">🔒 已验证</span>
                    <?php else: ?>
                        <span class="security-status security-unverified">⚠️ 待验证</span>
                    <?php endif; ?>
                <?php endif; ?>
                | 
                <a href="../api/logout.php" class="logout-btn">退出登录</a>
            </div>
        </div>
        
        <?php if ($message): ?>
            <div class="message"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <!-- 导航标签 -->
        <div class="nav-tabs">
            <button class="nav-tab active" onclick="switchTab('data')">数据管理</button>
            <button class="nav-tab" onclick="switchTab('resources')">远程资源导航</button>
            <button class="nav-tab" onclick="switchTab('ip-management')">IP黑名单管理</button>
            <button class="nav-tab" onclick="switchTab('second-password')">二级密码</button>
            <button class="nav-tab" onclick="switchTab('login-logs')">登录日志</button>
        </div>

        <!-- 数据管理标签页 -->
        <div id="data-tab" class="tab-content active">
            <div class="data-stats">
                <strong>账号状态:</strong> 
                <?php if ($user_data['expire_time'] > 0): ?>
                    <?php if (time() > $user_data['expire_time']): ?>
                        <span class="expired">● 已过期</span>
                    <?php else: ?>
                        <span class="time-remaining">● 剩余 <?php echo ceil(($user_data['expire_time'] - time()) / (24 * 60 * 60)); ?> 天</span>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="time-remaining">● 永久有效</span>
                <?php endif; ?>
                | <strong>数据统计:</strong> 共 <?php echo $total_items; ?> 条数据 | 
                <strong>当前页:</strong> <?php echo $current_page; ?>/<?php echo $total_pages; ?>
                <?php if (isset($user_data['second_password'])): ?>
                    | <strong>安全状态:</strong> 
                    <?php if ($second_password_verified): ?>
                        <span class="security-status security-verified">🔒 已验证</span>
                    <?php else: ?>
                        <span class="security-status security-unverified">⚠️ 待验证</span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- 分类标签 -->
            <div class="category-tabs">
                <a href="?category=all&page=1" class="category-tab <?php echo $current_category == 'all' ? 'active' : ''; ?>">
                    全部 (<?php echo $category_counts['all']; ?>)
                </a>
                <?php foreach ($all_categories as $key => $name): ?>
                    <?php if (isset($category_counts[$key]) && $category_counts[$key] > 0): ?>
                        <a href="?category=<?php echo $key; ?>&page=1" class="category-tab <?php echo $current_category == $key ? 'active' : ''; ?>">
                            <?php echo $name; ?> (<?php echo $category_counts[$key]; ?>)
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <div class="action-bar">
                <h2>接收到的数据</h2>
                <div class="action-buttons">
                    <input type="checkbox" id="selectAll" class="select-all" onchange="toggleSelectAll(this)">
                    <button type="button" class="copy-btn" onclick="copySelected()">复制选中</button>
                    <button type="button" class="delete-btn" onclick="deleteSelected()">删除选中</button>
                    <a href="?export=1&cat=<?php echo $current_category; ?>" class="export-btn">📥 导出当前分类</a>
                    <a href="../api/export_all_categories.php?username=<?php echo urlencode($username); ?>" class="export-btn">📥 导出全部分类</a>
                </div>
            </div>
            
            <!-- 危险操作区域 -->
            <div class="danger-actions">
                <form method="post" style="display: inline;" onsubmit="return confirm('确定要删除全部分类数据吗？此操作不可恢复！')">
                    <input type="hidden" name="action" value="delete_all_categories">
                    <button type="submit" class="delete-btn btn-danger">🗑️ 一键删除全部分类数据</button>
                </form>
            </div>
            
            <?php if (empty($current_page_data)): ?>
                <div class="empty-state">
                    <p>暂无数据</p>
                    <p style="margin-top: 10px; font-size: 14px; color: #999;">数据将在这里显示，最多保存7天</p>
                </div>
            <?php else: ?>
                <form id="dataForm" method="post">
                    <input type="hidden" name="action" value="delete_selected">
                    <?php foreach ($current_page_data as $index => $item): ?>
                        <div class="data-item" id="item-<?php echo $index; ?>">
                            <input type="checkbox" class="item-checkbox" name="selected_items[]" value="<?php echo htmlspecialchars($item['original_content']); ?>" onchange="updateItemSelection(this)">
                            <div class="data-content">
                                <div style="padding: 8px 0; line-height: 1.5; font-size: 14px;">
                                    <?php echo htmlspecialchars($item['decoded_content']); ?>
                                </div>
                                <div class="data-meta">
                                    🕒 <?php echo date('Y-m-d H:i:s', $item['timestamp']); ?> | 
                                    📍 <?php echo htmlspecialchars($item['ip']); ?> |
                                    📂 <?php echo htmlspecialchars($item['category_name']); ?>
                                </div>
                            </div>
                            <div class="item-actions">
                                <button type="button" class="item-copy-btn" onclick="copyToClipboard(this, '<?php echo addslashes($item['decoded_content']); ?>')">
                                    复制
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </form>
                
                <!-- 分页导航 -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($current_page > 1): ?>
                            <a href="?category=<?php echo $current_category; ?>&page=1" class="page-btn">首页</a>
                            <a href="?category=<?php echo $current_category; ?>&page=<?php echo $current_page - 1; ?>" class="page-btn">上一页</a>
                        <?php endif; ?>
                        
                        <span class="page-info">第 <?php echo $current_page; ?> 页 / 共 <?php echo $total_pages; ?> 页</span>
                        
                        <?php if ($current_page < $total_pages): ?>
                            <a href="?category=<?php echo $current_category; ?>&page=<?php echo $current_page + 1; ?>" class="page-btn">下一页</a>
                            <a href="?category=<?php echo $current_category; ?>&page=<?php echo $total_pages; ?>" class="page-btn">尾页</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- 资源导航标签页 -->
        <div id="resources-tab" class="tab-content">
            <div class="resources-section">
                <h2>远程资源导航管理</h2>
                
                <!-- 添加资源表单 -->
                <div class="resource-form">
                    <h3>添加新资源</h3>
                    <form method="post" id="resourceForm">
                        <input type="hidden" name="resource_action" value="add_resource" id="resourceAction">
                        <input type="hidden" name="resource_index" value="" id="resourceIndex">
                        <div class="form-group">
                            <label>图标URL:</label>
                            <div style="display: flex; gap: 10px; align-items: center;">
                                <input type="url" name="resource_icon" id="resourceIcon" placeholder="https://example.com/icon.png" required style="flex: 1;">
                                <input type="button" value="上传图片" onclick="document.getElementById('imageUpload').click()" style="padding: 8px 12px; background: #17a2b8; color: white; border: none; border-radius: 4px; cursor: pointer; white-space: nowrap;">
                            </div>
                            <input type="file" id="imageUpload" style="display: none;" onchange="uploadImage(this)">
                            
                            <!-- 添加进度条 -->
                            <div class="upload-progress" id="uploadProgress">
                                <div class="upload-progress-bar" id="uploadProgressBar"></div>
                            </div>
                            <div class="upload-status" id="uploadStatus"></div>
                            
                            <small style="color: #666; margin-top: 5px; display: block;">支持 JPG、PNG 等格式，最大 5MB</small>
                        </div>
                        <div class="form-group">
                            <label>资源名称:</label>
                            <input type="text" name="resource_name" id="resourceName" placeholder="百度" required>
                        </div>
                        <div class="form-group full-width">
                            <label>资源介绍:</label>
                            <textarea name="resource_description" id="resourceDescription" placeholder="这是一个搜索引擎"></textarea>
                        </div>
                        <div class="form-group full-width">
                            <label>资源链接:</label>
                            <input type="url" name="resource_url" id="resourceUrl" placeholder="https://www.baidu.com" required>
                        </div>
                        <button type="submit" class="export-btn" id="resourceSubmitBtn">添加资源</button>
                        <button type="button" class="edit-btn" id="resourceCancelBtn" style="display: none; margin-left: 10px;" onclick="cancelEdit()">取消编辑</button>
                    </form>
                </div>

                <!-- 资源列表 -->
                <h3>我的资源列表</h3>
                <?php if (empty($user_data['resources'])): ?>
                    <div class="empty-state">
                        <p>暂无资源</p>
                        <p style="margin-top: 10px; font-size: 14px; color: #999;">添加您的第一个资源吧！</p>
                    </div>
                <?php else: ?>
                    <div class="resource-list">
                        <?php foreach ($user_data['resources'] as $index => $resource): ?>
                            <div class="resource-card">
                                <div class="resource-header">
                                    <img src="<?php echo htmlspecialchars($resource['icon']); ?>" alt="图标" class="resource-icon" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNDAiIGhlaWdodD0iNDAiIHZpZXdCb3g9IjAgMCA0MCA0MCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHJlY3Qgd2lkdGg9IjQwIiBoZWlnaHQ9IjQwIiBmaWxsPSIjRjBGMEYwIi8+CjxwYXRoIGQ9Ik0yMCAxMkMxNS41ODIgMTIgMTIgMTUuNTgyIDEyIDIwQzEyIDI0LjQxOCAxNS41ODIgMjggMjAgMjhDMjQuNDE4IDI4IDI4IDI0LjQxOCAyOCAyMEMyOCAxNS41ODIgMjQuNDE4IDEyIDIwIDEyWk0yMCAyNkMxNi42ODYgMjYgMTQgMjMuMzE0IDE0IDIwQzE0IDE2LjY4NiAxNi42ODYgMTQgMjAgMTRDMjMuMzE0IDE0IDI2IDE2LjY4NiAyNiAyMEMyNiAyMy4zMTQgMjMuMzE0IDI2IDIwIDI2WiIgZmlsbD0iIzk5OTk5OSIvPgo8L3N2Zz4K'">
                                    <h4 class="resource-title"><?php echo htmlspecialchars($resource['name']); ?></h4>
                                </div>
                                <p class="resource-description"><?php echo htmlspecialchars($resource['description']); ?></p>
                                <a href="<?php echo htmlspecialchars($resource['url']); ?>" target="_blank" class="resource-link">访问资源</a>
                                <div class="resource-actions">
                                    <button type="button" class="edit-btn" onclick="editResource(<?php echo $index; ?>, '<?php echo addslashes($resource['icon']); ?>', '<?php echo addslashes($resource['name']); ?>', '<?php echo addslashes($resource['description']); ?>', '<?php echo addslashes($resource['url']); ?>')">编辑</button>
                                    <form method="post" style="display: inline;">
                                        <input type="hidden" name="resource_action" value="delete_resource">
                                        <input type="hidden" name="resource_index" value="<?php echo $index; ?>">
                                        <button type="submit" class="delete-btn" onclick="return confirm('确定删除这个资源吗？')">删除</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- 资源接口信息 -->
                <div style="margin-top: 40px; padding: 20px; background: #e9ecef; border-radius: 8px;">
                    <h3>资源接口信息</h3>
                    <p>您的资源接口地址：</p>
                    <code style="background: white; padding: 10px; border-radius: 4px; display: block; margin: 10px 0;">
                        <?php echo DOMAIN; ?>数据/api/user_resources.php?username=<?php echo urlencode($username); ?>
                    </code>
                    <p style="margin-top: 10px; font-size: 14px; color: #666;">
                        通过GET请求此接口可以获取您的资源列表文本格式数据
                    </p>
                </div>
            </div>
        </div>

        <!-- IP黑名单管理标签页 -->
        <div id="ip-management-tab" class="tab-content">
            <div class="ip-management-section">
                <h2>IP黑名单管理</h2>
                
                <!-- 添加IP表单 -->
                <div class="ip-form">
                    <h3>添加IP到黑名单</h3>
                    <form method="post">
                        <input type="hidden" name="ip_action" value="add_blacklist">
                        <div class="form-group">
                            <label>IP地址:</label>
                            <input type="text" name="ip_address" placeholder="例如: 192.168.1.1" required style="width: 300px;">
                        </div>
                        <button type="submit" class="export-btn">添加IP到黑名单</button>
                    </form>
                </div>

                <!-- IP黑名单列表 -->
                <h3>我的IP黑名单</h3>
                <?php if (empty($user_data['ip_blacklist'])): ?>
                    <div class="empty-state">
                        <p>暂无IP黑名单</p>
                        <p style="margin-top: 10px; font-size: 14px; color: #999;">添加您要屏蔽的IP地址</p>
                    </div>
                <?php else: ?>
                    <div class="ip-list">
                        <?php foreach ($user_data['ip_blacklist'] as $ip): ?>
                            <div class="ip-item">
                                <span class="ip-address"><?php echo htmlspecialchars($ip); ?></span>
                                <div class="ip-actions">
                                    <form method="post" style="display: inline;">
                                        <input type="hidden" name="ip_action" value="remove_blacklist">
                                        <input type="hidden" name="ip_address" value="<?php echo htmlspecialchars($ip); ?>">
                                        <button type="submit" class="remove-ip-btn" onclick="return confirm('确定要从黑名单中移除 <?php echo htmlspecialchars($ip); ?> 吗？')">移除</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- 清空黑名单按钮 -->
                    <div class="danger-actions">
                        <form method="post" onsubmit="return confirm('确定要清空所有IP黑名单吗？此操作不可恢复！')">
                            <input type="hidden" name="ip_action" value="clear_blacklist">
                            <button type="submit" class="delete-btn clear-all-btn">清空所有IP黑名单</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 二级密码标签页 -->
        <div id="second-password-tab" class="tab-content">
            <div class="second-password-section">
                <h2>二级密码管理</h2>
                
                <!-- 二级密码状态显示 -->
                <div class="second-password-status <?php echo isset($user_data['second_password']) ? 'status-enabled' : 'status-disabled'; ?>">
                    <h3>当前状态: <?php echo isset($user_data['second_password']) ? '已启用' : '未设置'; ?></h3>
                    <?php if (isset($user_data['second_password'])): ?>
                        <div class="password-info">
                            <p>✅ 二级密码已设置</p>
                            <p>设置时间: <?php echo isset($user_data['second_password_set_time']) ? date('Y-m-d H:i:s', $user_data['second_password_set_time']) : '未知'; ?></p>
                            <p>验证状态: <?php echo $second_password_verified ? '<span class="security-status security-verified">已验证</span>' : '<span class="security-status security-unverified">待验证</span>'; ?></p>
                            <p><small>二级密码用于增强账户安全性，在进行敏感操作时需要验证</small></p>
                        </div>
                    <?php else: ?>
                        <div class="password-info">
                            <p>❌ 未设置二级密码</p>
                            <p><small>建议设置二级密码以增强账户安全性</small></p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 设置/修改二级密码表单 -->
                <div class="second-password-form">
                    <h3><?php echo isset($user_data['second_password']) ? '修改二级密码' : '设置二级密码'; ?></h3>
                    <form method="post">
                        <input type="hidden" name="second_password_action" value="set_second_password">
                        <div class="form-group">
                            <label>新二级密码:</label>
                            <input type="password" name="new_second_password" placeholder="请输入新二级密码（至少4位）" required style="width: 300px;">
                        </div>
                        <div class="form-group">
                            <label>确认二级密码:</label>
                            <input type="password" name="confirm_second_password" placeholder="请再次输入新二级密码" required style="width: 300px;">
                        </div>
                        <button type="submit" class="export-btn"><?php echo isset($user_data['second_password']) ? '更新二级密码' : '设置二级密码'; ?></button>
                    </form>
                </div>

                <!-- 移除二级密码 -->
                <?php if (isset($user_data['second_password'])): ?>
                    <div class="danger-actions">
                        <form method="post" onsubmit="return confirm('确定要移除二级密码吗？这将降低账户安全性！')">
                            <input type="hidden" name="second_password_action" value="remove_second_password">
                            <button type="submit" class="delete-btn">移除二级密码</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 登录日志标签页 -->
        <div id="login-logs-tab" class="tab-content">
            <div class="login-logs-section">
                <h2>登录日志</h2>
                <p>最近50次登录记录</p>
                
                <?php if (empty($user_data['login_logs'])): ?>
                    <div class="empty-state">
                        <p>暂无登录记录</p>
                    </div>
                <?php else: ?>
                    <table class="login-logs-table">
                        <thead>
                            <tr>
                                <th>登录时间</th>
                                <th>IP地址</th>
                                <th>设备信息</th>
                                <th>Session ID</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($user_data['login_logs'] as $log): ?>
                                <tr>
                                    <td><?php echo date('Y-m-d H:i:s', $log['timestamp']); ?></td>
                                    <td class="log-ip"><?php echo htmlspecialchars($log['ip']); ?></td>
                                    <td class="log-user-agent" title="<?php echo htmlspecialchars($log['user_agent']); ?>">
                                        <?php echo htmlspecialchars($log['user_agent']); ?>
                                    </td>
                                    <td><code><?php echo substr($log['session_id'], 0, 8) . '...'; ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // 复制文本到剪贴板
        function copyToClipboard(button, text) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            document.body.appendChild(textarea);
            textarea.select();
            
            try {
                const successful = document.execCommand('copy');
                if (successful) {
                    const originalText = button.innerHTML;
                    button.innerHTML = '已复制';
                    button.classList.add('copied');
                    
                    setTimeout(() => {
                        button.innerHTML = originalText;
                        button.classList.remove('copied');
                    }, 2000);
                }
            } catch (err) {
                console.error('复制失败:', err);
                alert('复制失败，请手动选择文本复制');
            }
            
            document.body.removeChild(textarea);
        }

        // 全选/取消全选
        function toggleSelectAll(checkbox) {
            const checkboxes = document.querySelectorAll('.item-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = checkbox.checked;
                updateItemSelection(cb);
            });
        }

        // 更新项目选中状态
        function updateItemSelection(checkbox) {
            const item = checkbox.closest('.data-item');
            if (checkbox.checked) {
                item.classList.add('selected');
            } else {
                item.classList.remove('selected');
                document.getElementById('selectAll').checked = false;
            }
        }

        // 复制选中的内容
        function copySelected() {
            const selectedCheckboxes = document.querySelectorAll('.item-checkbox:checked');
            if (selectedCheckboxes.length === 0) {
                alert('请先选择要复制的数据');
                return;
            }

            let textToCopy = '';
            selectedCheckboxes.forEach((checkbox, index) => {
                const item = checkbox.closest('.data-item');
                const content = item.querySelector('.data-content div').textContent;
                textToCopy += content + '\n';
            });

            copyToClipboard(null, textToCopy.trim());
            alert(`已复制 ${selectedCheckboxes.length} 条数据到剪贴板`);
        }

        // 删除选中的内容
        function deleteSelected() {
            const selectedCheckboxes = document.querySelectorAll('.item-checkbox:checked');
            if (selectedCheckboxes.length === 0) {
                alert('请先选择要删除的数据');
                return;
            }

            if (confirm(`确定要删除选中的 ${selectedCheckboxes.length} 条数据吗？此操作不可恢复！`)) {
                document.getElementById('dataForm').submit();
            }
        }

        // 标签页切换
        function switchTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            document.querySelectorAll('.nav-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            document.getElementById(tabName + '-tab').classList.add('active');
            event.target.classList.add('active');
        }

        // 编辑资源
        function editResource(index, icon, name, description, url) {
            document.getElementById('resourceAction').value = 'edit_resource';
            document.getElementById('resourceIndex').value = index;
            document.getElementById('resourceIcon').value = icon;
            document.getElementById('resourceName').value = name;
            document.getElementById('resourceDescription').value = description;
            document.getElementById('resourceUrl').value = url;
            document.getElementById('resourceSubmitBtn').textContent = '更新资源';
            document.getElementById('resourceCancelBtn').style.display = 'inline-block';
            
            document.getElementById('resourceForm').scrollIntoView({ behavior: 'smooth' });
        }

        // 取消编辑
        function cancelEdit() {
            document.getElementById('resourceAction').value = 'add_resource';
            document.getElementById('resourceIndex').value = '';
            document.getElementById('resourceIcon').value = '';
            document.getElementById('resourceName').value = '';
            document.getElementById('resourceDescription').value = '';
            document.getElementById('resourceUrl').value = '';
            document.getElementById('resourceSubmitBtn').textContent = '添加资源';
            document.getElementById('resourceCancelBtn').style.display = 'none';
        }

        // 添加键盘快捷键支持
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'a') {
                e.preventDefault();
                document.getElementById('selectAll').click();
            }
            if ((e.ctrlKey || e.metaKey) && e.key === 'c') {
                const selection = window.getSelection().toString();
                if (!selection) {
                    const selectedCheckboxes = document.querySelectorAll('.item-checkbox:checked');
                    if (selectedCheckboxes.length > 0) {
                        e.preventDefault();
                        copySelected();
                    }
                }
            }
        });

        // 页面加载完成后提示
        document.addEventListener('DOMContentLoaded', function() {
            console.log('用户后台已加载');
            
            const hash = window.location.hash.replace('#', '');
            if (hash && document.getElementById(hash + '-tab')) {
                switchTab(hash);
                document.querySelector('.nav-tab[onclick="switchTab(\'' + hash + '\')"]').click();
            }
        });
// 图片上传功能（带进度条）
function uploadImage(input) {
    const file = input.files[0];
    if (!file) return;
    
    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    if (!allowedTypes.includes(file.type)) {
        alert('请上传图片文件（JPG、PNG、GIF、WebP）');
        return;
    }
    
    if (file.size > 5 * 1024 * 1024) {
        alert('图片大小不能超过 5MB');
        return;
    }
    
    const uploadBtn = input.previousElementSibling;
    const originalText = uploadBtn.value;
    uploadBtn.value = '上传中...';
    uploadBtn.disabled = true;
    
    const progressBar = document.getElementById('uploadProgressBar');
    const progressContainer = document.getElementById('uploadProgress');
    const statusText = document.getElementById('uploadStatus');
    
    progressContainer.style.display = 'block';
    statusText.style.display = 'block';
    statusText.textContent = '准备上传...';
    progressBar.style.width = '0%';
    
    const formData = new FormData();
    formData.append('file', file);
    
    const xhr = new XMLHttpRequest();
    
    xhr.upload.addEventListener('progress', function(e) {
        if (e.lengthComputable) {
            const percentComplete = (e.loaded / e.total) * 100;
            progressBar.style.width = percentComplete + '%';
            statusText.textContent = '上传中: ' + Math.round(percentComplete) + '%';
        }
    });
    
    xhr.addEventListener('load', function() {
        if (xhr.status === 200) {
            try {
                const data = JSON.parse(xhr.responseText);
                if (data.errno == 0) {
                    progressBar.style.width = '100%';
                    statusText.textContent = '上传成功！';
                    statusText.style.color = '#28a745';
                    
                    document.getElementById('resourceIcon').value = data.data.url;
                    
                    setTimeout(() => {
                        progressContainer.style.display = 'none';
                        statusText.style.display = 'none';
                    }, 2000);
                } else {
                    throw new Error(data.message || '上传失败');
                }
            } catch (error) {
                showUploadError('解析响应失败: ' + error.message);
            }
        } else {
            showUploadError('网络错误: ' + xhr.status);
        }
        
        uploadBtn.value = originalText;
        uploadBtn.disabled = false;
        input.value = '';
    });
    
    xhr.addEventListener('error', function() {
        showUploadError('网络连接失败');
        uploadBtn.value = originalText;
        uploadBtn.disabled = false;
        input.value = '';
    });
    
    xhr.open('POST', 'https://api.xinyew.cn/api/360tc');
    xhr.send(formData);
}

// 显示上传错误
function showUploadError(message) {
    const progressBar = document.getElementById('uploadProgressBar');
    const statusText = document.getElementById('uploadStatus');
    
    progressBar.style.width = '100%';
    progressBar.style.background = '#dc3545';
    statusText.textContent = '上传失败: ' + message;
    statusText.style.color = '#dc3545';
    
    setTimeout(() => {
        document.getElementById('uploadProgress').style.display = 'none';
        statusText.style.display = 'none';
        progressBar.style.background = 'linear-gradient(90deg, #17a2b8, #20c997)';
    }, 3000);
}
    </script>
</body>
</html>