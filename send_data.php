<?php
require_once(__DIR__ . '/../config.php');

// 无频率限制，直接处理请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, '只支持POST请求');
}

$username = trim($_POST['username'] ?? '');
$category_name = trim($_POST['category'] ?? ''); // 分类名称
$data_content = trim($_POST['data'] ?? '');

if (empty($username) || empty($data_content)) {
    json_response(false, '用户名和数据内容不能为空');
}

// 如果没传分类，使用默认分类
if (empty($category_name)) {
    $category_name = 'default';
}

$user_file = USERS_DIR . $username . '.json';

if (!file_exists($user_file)) {
    json_response(false, '用户不存在');
}

$user_data = json_decode(file_get_contents($user_file), true);

// 🔧 新增：检查IP黑名单
$client_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (isset($user_data['ip_blacklist']) && is_array($user_data['ip_blacklist'])) {
    if (in_array($client_ip, $user_data['ip_blacklist'])) {
        json_response(false, '您的IP已被该用户拉黑，无法发送数据');
    }
}

// 检查账号是否过期
if ($user_data['expire_time'] > 0 && time() > $user_data['expire_time']) {
    json_response(false, '用户账号已过期');
}

// 验证base64数据
if (!preg_match('/^[a-zA-Z0-9\/\r\n+]*={0,2}$/', $data_content)) {
    json_response(false, '数据格式错误，必须是有效的base64编码');
}

// 尝试解码验证
$decoded = base64_decode($data_content, true);
if ($decoded === false) {
    json_response(false, 'base64数据解码失败');
}

// 动态分类处理
if (!isset($user_data['custom_categories'])) {
    $user_data['custom_categories'] = [];
}

// 如果分类不存在，自动创建
$category_key = md5($category_name); // 使用MD5作为分类键名
if (!isset($user_data['custom_categories'][$category_key])) {
    $user_data['custom_categories'][$category_key] = $category_name;
}

// 存储数据（包含分类信息）
$data_item = [
    'content' => $data_content, // 存储原始base64
    'decoded_content' => $decoded, // 存储解码后的内容
    'category_key' => $category_key,
    'category_name' => $category_name,
    'domain' => $_SERVER['HTTP_HOST'] ?? 'unknown',
    'timestamp' => time(),
    'ip' => $client_ip
];

$user_data['data'][] = $data_item;

// 不限制数据条数，但会自动清理7天前的数据
if (file_put_contents($user_file, json_encode($user_data, JSON_PRETTY_PRINT))) {
    json_response(true, '数据发送成功', [
        'timestamp' => date('Y-m-d H:i:s'),
        'category' => $category_name,
        'data_length' => strlen($data_content),
        'client_ip' => $client_ip
    ]);
} else {
    json_response(false, '数据发送失败');
}
?>