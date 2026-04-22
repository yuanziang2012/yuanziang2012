<?php
// 用户资源导航接口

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
    header('Content-Type: text/plain');
    die('用户名不能为空');
}

$user_file = USERS_DIR . $username . '.json';

if (!file_exists($user_file)) {
    header('Content-Type: text/plain');
    die('用户不存在');
}

$user_data = json_decode(file_get_contents($user_file), true);

// 设置响应头为纯文本
header('Content-Type: text/plain; charset=utf-8');

// 检查用户是否有资源
if (empty($user_data['resources'])) {
    die('该用户暂无资源');
}

// 按照指定格式输出资源
$output = "";
foreach ($user_data['resources'] as $resource) {
    $output .= "图标：" . $resource['icon'] . "；名称：" . $resource['name'] . "；介绍：" . $resource['description'] . "；链接：" . $resource['url'] . "；\n";
}

echo trim($output);
?>