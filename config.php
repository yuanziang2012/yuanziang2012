<?php
// 配置文件 - 修复域名和路径配置

// 在文件开头关闭错误显示
error_reporting(0);
ini_set('display_errors', 0);

// 确保没有BOM头或其他输出
if (ob_get_length()) {
    ob_clean();
}

// 使用绝对路径避免问题
$base_dir = dirname(__FILE__);
define('BASE_PATH', $base_dir);
define('USERS_DIR', $base_dir . '/users/');

// 自动检测域名 - 修复www问题
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'];
define('DOMAIN', $protocol . $host . '/');

// 定义基础URL路径
define('BASE_URL', DOMAIN . '/');

define('DATA_MAX_DAYS', 7); // 数据最多存储7天

// 预定义分类（可根据需要修改）
$categories = [
    'default' => '默认分类',
    'system' => '系统消息',
    'notification' => '通知公告',
    'data' => '数据记录',
    'log' => '日志信息',
    'other' => '其他'
];

// 创建必要的目录
if (!is_dir(USERS_DIR)) {
    if (!mkdir(USERS_DIR, 0755, true)) {
        // 静默失败，不输出错误
    }
}

// 创建 .htaccess 文件来保护用户数据
$htaccess_content = '# 禁止直接访问所有文件
Order Deny,Allow
Deny from all

# 允许空目录显示（可选）
Options -Indexes

# 设置文件类型头
<FilesMatch "\.(json)$">
    ForceType text/plain
</FilesMatch>';

$htaccess_file = USERS_DIR . '.htaccess';
if (!file_exists($htaccess_file)) {
    file_put_contents($htaccess_file, $htaccess_content);
}

// 通用响应函数
function json_response($success, $message = '', $data = []) {
    if (ob_get_length()) {
        ob_clean();
    }
    header('Content-Type: application/json');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

// 自动清理过期数据函数
function auto_cleanup_data() {
    if (!is_dir(USERS_DIR)) {
        return 0;
    }
    
    $files = glob(USERS_DIR . '*.json');
    $current_time = time();
    $cleaned_count = 0;
    
    foreach ($files as $file) {
        if (!file_exists($file)) {
            continue;
        }
        
        $file_content = file_get_contents($file);
        if ($file_content === false) {
            continue;
        }
        
        $user_data = json_decode($file_content, true);
        if ($user_data === null) {
            continue;
        }
        
        $has_changes = false;
        
        // 清理超过7天的数据
        if (!empty($user_data['data'])) {
            $new_data = [];
            foreach ($user_data['data'] as $item) {
                if (isset($item['timestamp']) && ($current_time - $item['timestamp'] <= DATA_MAX_DAYS * 24 * 60 * 60)) {
                    $new_data[] = $item;
                }
            }
            
            if (count($new_data) !== count($user_data['data'])) {
                $user_data['data'] = $new_data;
                $has_changes = true;
                $cleaned_count += (count($user_data['data']) - count($new_data));
            }
        }
        
        if ($has_changes) {
            file_put_contents($file, json_encode($user_data, JSON_PRETTY_PRINT));
        }
    }
    
    return $cleaned_count;
}

// 每次请求都执行自动清理
auto_cleanup_data();
?>