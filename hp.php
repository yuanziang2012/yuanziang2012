<?php
error_reporting(0);
header('Content-Type: text/plain; charset=utf-8');

date_default_timezone_set('Asia/Shanghai');

$config_path = dirname(__FILE__) . '/config.php';
if (!file_exists($config_path)) {
    echo '系统配置错误';
    exit;
}
require_once($config_path);

$access_token = $_GET['access_token'] ?? '';

if (empty($access_token)) {
    echo '缺少access_token参数';
    exit;
}

$client_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if (strlen($access_token) !== 32 || !preg_match('/^[a-zA-Z0-9]+$/', $access_token)) {
    echo '鉴权失败：Token格式错误';
    exit;
}

function getAppId($access_token) {
    $url = "https://openmobile.qq.com/oauth2.0/me?access_token=" . urlencode($access_token);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($response !== false && $httpCode === 200) {
        $response = substr($response, strpos($response, '(') + 1, strrpos($response, ')') - strpos($response, '(') - 1);
        $data = json_decode($response, true);
        if (isset($data['client_id']) && isset($data['openid'])) {
            return $data;
        }
    }
    return null;
}

$appData = getAppId($access_token);
if ($appData === null) {
    echo '鉴权失败：无法获取应用数据';
    exit;
}

if ($appData['client_id'] != 1106467070) {
    echo '数据异常，非和平精英数据';
    exit;
}

$openid = $appData['openid'];

$androidUrl = 'https://comm.aci.game.qq.com/main?game=cjm&area=2&platid=1&sCloudApiName=ams.gameattr.role';

$headers = [
    'Referer: https://gp.qq.com/',
    'Cookie: acctype=qc; openid=' . $openid . '; access_token=' . $access_token . '; appid=1106467070',
    'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36'
];

function makeApiRequest($url, $headers) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    
    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);
    
    return [
        'response' => $response,
        'error' => $error
    ];
}

function getRank($score) {
    if ($score >= 1200 && $score < 1700) {
        return '青铜';
    } elseif ($score >= 1700 && $score < 2200) {
        return '白银';
    } elseif ($score >= 2200 && $score < 2700) {
        return '黄金';
    } elseif ($score >= 2700 && $score < 3200) {
        return '铂金';
    } elseif ($score >= 3200 && $score < 3700) {
        return '钻石';
    } elseif ($score >= 3700 && $score < 4200) {
        return '皇冠';
    } elseif ($score >= 4200) {
        if ($score >= 4300) {
            $stars = floor(($score - 4300) / 100) + 1;
            return '王牌 ' . $stars . '星';
        } else {
            return '王牌';
        }
    } else {
        return '未知段位';
    }
}

function processResponse($response) {
    if (preg_match("/data:'(.*?)'/", $response, $matches)) {
        $encodedData = $matches[1];
        $decodedData = urldecode($encodedData);
        parse_str($decodedData, $characterData);
        
        return [
            'charac_name' => $characterData['charac_name'] ?? '未知',
            'level' => $characterData['level'] ?? 0,
            'tppseasonduorating' => $characterData['tppseasonduorating'] ?? 1200,
            'historyhighestranktimes' => $characterData['historyhighestranktimes'] ?? 0,
            'is_online' => $characterData['is_online'] ?? 0,
            'reli' => $characterData['reli'] ?? 0,
            'lastlogintime' => $characterData['lastlogintime'] ?? 0
        ];
    }
    return null;
}

$androidResult = makeApiRequest($androidUrl, $headers);

if ($androidResult['error']) {
    echo '请求错误: ' . $androidResult['error'];
    exit;
}

$data = processResponse($androidResult['response']);

if ($data === null) {
    echo '账号异常或无数据';
    exit;
}

$lastLoginTime = $data['lastlogintime'];
$currentTime = time();
$diffSeconds = $currentTime - $lastLoginTime;
$diffHours = floor($diffSeconds / 3600);
$diffMinutes = floor(($diffSeconds % 3600) / 60);
$lastLoginFormatted = date('Y-m-d_H:i:s', $lastLoginTime);
$onlineStatus = $data['is_online'] == 1 ? '是' : '否';
$rankName = getRank($data['tppseasonduorating']);

$output = '[安卓区]名字:' . $data['charac_name'] . 
    '---等级:' . $data['level'] . 
    '---段位:' . $data['tppseasonduorating'] . '(' . $rankName . ')' .
    '---历史印记:' . $data['historyhighestranktimes'] . 
    '---在线状态:' . $onlineStatus . 
    '---热力值:' . $data['reli'] . 
    '---上次登录时间:' . $lastLoginFormatted . '(' . $diffHours . '小时' . $diffMinutes . '分钟)' .
    '---修复数据:_access_token=' . $access_token . '&expires_in=5184000&openid=' . $openid . '&pay_token=' . $openid . '&';

echo $output . "\nby辞白QQ3511181774";
?>