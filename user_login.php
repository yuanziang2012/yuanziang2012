<?php
require_once(__DIR__ . '/../config.php');

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, '只支持POST请求');
}

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($username) || empty($password)) {
    json_response(false, '用户名和密码不能为空');
}

$user_file = USERS_DIR . $username . '.json';

if (!file_exists($user_file)) {
    json_response(false, '用户不存在');
}

$user_data = json_decode(file_get_contents($user_file), true);

// 检查密码
if (!password_verify($password, $user_data['password'])) {
    json_response(false, '密码错误');
}

// 检查账号是否过期
if ($user_data['expire_time'] > 0 && time() > $user_data['expire_time']) {
    json_response(false, '账号已过期');
}

// 更新最后登录时间
$user_data['last_login'] = time();

// 记录登录日志
if (!isset($user_data['login_logs']) || !is_array($user_data['login_logs'])) {
    $user_data['login_logs'] = [];
}

$login_log = [
    'timestamp' => time(),
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
    'session_id' => session_id()
];

// 添加到日志开头
array_unshift($user_data['login_logs'], $login_log);

// 限制日志数量（保留最近50条）
if (count($user_data['login_logs']) > 50) {
    $user_data['login_logs'] = array_slice($user_data['login_logs'], 0, 50);
}

file_put_contents($user_file, json_encode($user_data, JSON_PRETTY_PRINT));

// 设置session
$_SESSION['user_logged_in'] = true;
$_SESSION['username'] = $username;

json_response(true, '登录成功', [
    'redirect' => DOMAIN . '数据/user/'
]);
?>