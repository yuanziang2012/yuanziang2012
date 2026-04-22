<?php
// 管理员管理接口 - 完整版本

// 彻底关闭所有错误显示
error_reporting(0);
ini_set('display_errors', 0);

// 清理所有输出缓冲区
while (ob_get_level()) {
    ob_end_clean();
}

// 直接定义配置，避免包含问题
define('USERS_DIR', dirname(__DIR__) . '/users/');
$valid_password = '1';

// 确保目录存在
if (!is_dir(USERS_DIR)) {
    mkdir(USERS_DIR, 0755, true);
}

// 处理请求
header('Content-Type: application/json');

// 安全检查：禁止直接访问
if (isset($_SERVER['HTTP_REFERER'])) {
    $referer = parse_url($_SERVER['HTTP_REFERER']);
    $host = $_SERVER['HTTP_HOST'];
    
    if (!isset($referer['host']) || $referer['host'] !== $host) {
        echo json_encode(['success' => false, 'message' => '访问被拒绝']);
        exit;
    }
}

// 检查权限
if (!isset($_POST['admin_password']) || trim($_POST['admin_password']) !== $valid_password) {
    echo json_encode(['success' => false, 'message' => '请先登录管理员账号']);
    exit;
}

$action = $_POST['action'] ?? '';

// 用户文件操作函数
function getUserFilePath($username) {
    return USERS_DIR . $username . '.json';
}

function userFileExists($username) {
    return file_exists(getUserFilePath($username));
}

function readUserData($username) {
    $file_path = getUserFilePath($username);
    if (!file_exists($file_path)) {
        return null;
    }
    
    $content = file_get_contents($file_path);
    if ($content === false) {
        return null;
    }
    
    return json_decode($content, true);
}

function writeUserData($username, $data) {
    $file_path = getUserFilePath($username);
    return file_put_contents($file_path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

switch ($action) {
    case 'create_user':
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $expire_days = intval($_POST['expire_days'] ?? 0);
        
        if (empty($username) || empty($password)) {
            echo json_encode(['success' => false, 'message' => '用户名和密码不能为空']);
            exit;
        }
        
        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
            echo json_encode(['success' => false, 'message' => '用户名只能包含字母、数字和下划线，长度3-20位']);
            exit;
        }
        
        if (userFileExists($username)) {
            echo json_encode(['success' => false, 'message' => '用户名已存在']);
            exit;
        }
        
        $user_data = [
            'username' => $username,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'create_time' => time(),
            'create_by' => '管理员',
            'expire_time' => $expire_days > 0 ? time() + ($expire_days * 24 * 60 * 60) : 0,
            'last_login' => 0,
            'data' => [],
            'login_logs' => []
        ];
        
        if (writeUserData($username, $user_data)) {
            echo json_encode(['success' => true, 'message' => '用户创建成功', 'data' => ['username' => $username]]);
        } else {
            echo json_encode(['success' => false, 'message' => '用户创建失败']);
        }
        break;
        
    case 'set_expire':
        $username = trim($_POST['username'] ?? '');
        $expire_days = intval($_POST['expire_days'] ?? 0);
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => '用户名不能为空']);
            exit;
        }
        
        $user_data = readUserData($username);
        if ($user_data === null) {
            echo json_encode(['success' => false, 'message' => '用户不存在']);
            exit;
        }
        
        if ($expire_days === 0) {
            $user_data['expire_time'] = 0;
        } else {
            $user_data['expire_time'] = time() + ($expire_days * 24 * 60 * 60);
        }
        
        if (writeUserData($username, $user_data)) {
            echo json_encode(['success' => true, 'message' => '账号时长设置成功']);
        } else {
            echo json_encode(['success' => false, 'message' => '设置失败']);
        }
        break;
        
    case 'delete_user':
        $username = trim($_POST['username'] ?? '');
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => '用户名不能为空']);
            exit;
        }
        
        $file_path = getUserFilePath($username);
        if (!file_exists($file_path)) {
            echo json_encode(['success' => false, 'message' => '用户不存在']);
            exit;
        }
        
        if (unlink($file_path)) {
            echo json_encode(['success' => true, 'message' => '用户删除成功']);
        } else {
            echo json_encode(['success' => false, 'message' => '用户删除失败']);
        }
        break;
        
    case 'get_user_password':
        $username = trim($_POST['username'] ?? '');
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => '用户名不能为空']);
            exit;
        }
        
        $user_data = readUserData($username);
        if ($user_data === null) {
            echo json_encode(['success' => false, 'message' => '用户不存在']);
            exit;
        }
        
        if (isset($user_data['password'])) {
            echo json_encode(['success' => true, 'message' => '获取密码成功', 'data' => ['password_hash' => $user_data['password']]]);
        } else {
            echo json_encode(['success' => false, 'message' => '密码信息不存在']);
        }
        break;
        
    case 'reset_password':
        $username = trim($_POST['username'] ?? '');
        $new_password = trim($_POST['new_password'] ?? '');
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => '用户名不能为空']);
            exit;
        }
        
        if (empty($new_password)) {
            echo json_encode(['success' => false, 'message' => '新密码不能为空']);
            exit;
        }
        
        $user_data = readUserData($username);
        if ($user_data === null) {
            echo json_encode(['success' => false, 'message' => '用户不存在']);
            exit;
        }
        
        $user_data['password'] = password_hash($new_password, PASSWORD_DEFAULT);
        
        if (writeUserData($username, $user_data)) {
            echo json_encode(['success' => true, 'message' => '密码重置成功']);
        } else {
            echo json_encode(['success' => false, 'message' => '密码重置失败']);
        }
        break;

    case 'get_user_second_password':
        $username = trim($_POST['username'] ?? '');
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => '用户名不能为空']);
            exit;
        }
        
        $user_data = readUserData($username);
        if ($user_data === null) {
            echo json_encode(['success' => false, 'message' => '用户不存在']);
            exit;
        }
        
        $has_second_password = isset($user_data['second_password']);
        $second_password_hash = $has_second_password ? $user_data['second_password'] : '';
        
        echo json_encode([
            'success' => true, 
            'message' => '获取二级密码信息成功', 
            'data' => [
                'has_second_password' => $has_second_password,
                'second_password_hash' => $second_password_hash
            ]
        ]);
        break;

    case 'reset_second_password':
        $username = trim($_POST['username'] ?? '');
        $new_second_password = trim($_POST['new_second_password'] ?? '');
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => '用户名不能为空']);
            exit;
        }
        
        if (empty($new_second_password)) {
            echo json_encode(['success' => false, 'message' => '新二级密码不能为空']);
            exit;
        }
        
        $user_data = readUserData($username);
        if ($user_data === null) {
            echo json_encode(['success' => false, 'message' => '用户不存在']);
            exit;
        }
        
        $user_data['second_password'] = password_hash($new_second_password, PASSWORD_DEFAULT);
        $user_data['second_password_set_time'] = time();
        
        if (writeUserData($username, $user_data)) {
            echo json_encode(['success' => true, 'message' => '二级密码重置成功']);
        } else {
            echo json_encode(['success' => false, 'message' => '二级密码重置失败']);
        }
        break;

    case 'remove_second_password':
        $username = trim($_POST['username'] ?? '');
        
        if (empty($username)) {
            echo json_encode(['success' => false, 'message' => '用户名不能为空']);
            exit;
        }
        
        $user_data = readUserData($username);
        if ($user_data === null) {
            echo json_encode(['success' => false, 'message' => '用户不存在']);
            exit;
        }
        
        if (isset($user_data['second_password'])) {
            unset($user_data['second_password']);
        }
        if (isset($user_data['second_password_set_time'])) {
            unset($user_data['second_password_set_time']);
        }
        
        if (writeUserData($username, $user_data)) {
            echo json_encode(['success' => true, 'message' => '二级密码移除成功']);
        } else {
            echo json_encode(['success' => false, 'message' => '二级密码移除失败']);
        }
        break;
        
    case 'list_users':
        $users = [];
        
        if (!is_dir(USERS_DIR)) {
            echo json_encode(['success' => false, 'message' => '用户目录不存在']);
            exit;
        }
        
        $files = glob(USERS_DIR . '*.json');
        
        if (empty($files)) {
            echo json_encode(['success' => true, 'message' => '暂无用户', 'data' => []]);
            exit;
        }
        
        foreach ($files as $file) {
            if (!file_exists($file)) continue;
            
            $file_content = file_get_contents($file);
            if ($file_content === false) continue;
            
            $user_data = json_decode($file_content, true);
            if ($user_data === null) continue;
            
            $current_time = time();
            $valid_data = [];
            
            if (isset($user_data['data']) && is_array($user_data['data'])) {
                foreach ($user_data['data'] as $item) {
                    if (isset($item['timestamp']) && ($current_time - $item['timestamp'] <= 7 * 24 * 60 * 60)) {
                        $valid_data[] = $item;
                    }
                }
            }
            
            $users[] = [
                'username' => $user_data['username'] ?? '未知',
                'create_time' => isset($user_data['create_time']) ? date('Y-m-d H:i:s', $user_data['create_time']) : '未知',
                'create_by' => $user_data['create_by'] ?? '系统',
                'expire_time' => isset($user_data['expire_time']) && $user_data['expire_time'] > 0 ? date('Y-m-d H:i:s', $user_data['expire_time']) : '永久',
                'last_login' => isset($user_data['last_login']) && $user_data['last_login'] > 0 ? date('Y-m-d H:i:s', $user_data['last_login']) : '从未登录',
                'data_count' => count($valid_data),
                'has_second_password' => isset($user_data['second_password']),
                'status' => (isset($user_data['expire_time']) && $user_data['expire_time'] > 0 && $current_time > $user_data['expire_time']) ? '已过期' : '正常'
            ];
        }
        
        echo json_encode(['success' => true, 'message' => '获取用户列表成功', 'data' => $users]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => '未知操作']);
}
?>