<?php
// 全部分类数据导出接口

// 关闭错误显示
error_reporting(0);
ini_set('display_errors', 0);

// 清理输出缓冲区
while (ob_get_level()) {
    ob_end_clean();
}

// 直接定义配置
define('USERS_DIR', dirname(__DIR__) . '/users/');

$username = trim($_GET['username'] ?? '');

if (empty($username)) {
    header('HTTP/1.1 400 Bad Request');
    die('用户名不能为空');
}

$user_file = USERS_DIR . $username . '.json';

if (!file_exists($user_file)) {
    header('HTTP/1.1 404 Not Found');
    die('用户不存在');
}

$user_data = json_decode(file_get_contents($user_file), true);

// 检查二级密码验证（通过session）
session_start();
if (isset($user_data['second_password'])) {
    if (!isset($_SESSION['second_password_verified']) || $_SESSION['second_password_verified'] !== true) {
        header('HTTP/1.1 403 Forbidden');
        die('请先验证二级密码');
    }
    
    // 检查验证是否过期（30分钟）
    if (time() - $_SESSION['second_password_verify_time'] > 1800) {
        header('HTTP/1.1 403 Forbidden');
        die('二级密码验证已过期，请重新验证');
    }
}

// 设置响应头为文件下载
header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $username . '_all_data.txt"');

$current_time = time();
$export_content = "";

$unique_contents = [];
$recent_data = [];

foreach ($user_data['data'] as $item) {
    if ($current_time - $item['timestamp'] <= 7 * 24 * 60 * 60) {
        // 去重处理
        $content_key = $item['category_key'] . '|' . $item['decoded_content'];
        if (!in_array($content_key, $unique_contents)) {
            $unique_contents[] = $content_key;
            $recent_data[] = [
                'decoded_content' => $item['decoded_content'],
                'timestamp' => $item['timestamp'],
                'category_name' => $item['category_name'],
                'ip' => $item['ip']
            ];
        }
    }
}

$recent_data = array_reverse($recent_data);

// 导出格式：时间+分类+内容
foreach ($recent_data as $item) {
    $export_content .= date('Y-m-d H:i:s', $item['timestamp']) . " [" . $item['category_name'] . "] " . $item['decoded_content'] . "\n";
}

echo $export_content;
?>