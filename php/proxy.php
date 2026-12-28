<?php
include_once 'config.php';
include_once "datatype.php";
include_once 'permission.php';

// Zip-code geocoding for the public registration page: no login required.
// This is deliberately narrow -- the caller supplies only a zip code, the
// Google URL and API key are built server-side, so this cannot be used as
// a general-purpose open proxy. The key comes from the server config
// (data/config.php googleGeocodingApiKey, i.e. the GOOGLE_GEOCODING_API_KEY
// environment variable) and is never sent to the browser.
if (isset($_GET['geo'])) {
  header('Content-Type: application/json');
  $zip = trim($_GET['geo']);
  if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]{1,9}$/', $zip)) {
    echo '{"status":"INVALID_REQUEST"}';
    exit();
  }
  $apiKey = !empty($config->googleGeocodingApiKey) ?
      $config->googleGeocodingApiKey : getenv('GOOGLE_GEOCODING_API_KEY');
  if (empty($apiKey)) {
    echo '{"status":"ERROR","error_message":"Geocoding not configured"}';
    exit();
  }
  $url = 'https://maps.googleapis.com/maps/api/geocode/json' .
      '?language=en&address=' . urlencode($zip) .
      '&key=' . urlencode($apiKey);
  $ch = curl_init($url);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
  curl_setopt($ch, CURLOPT_TIMEOUT, 15);
  $body = curl_exec($ch);
  curl_close($ch);
  echo $body === false ? '{"status":"ERROR"}' : $body;
  exit();
}

if (empty($config->zbServiceUrl)) {
  echo '{"error": "Proxy disabled"}';
  exit();
}

if (empty($_SESSION["user"])) {
  echo '{"error": "login needed"}';
  exit();
} else {
  $user = unserialize($_SESSION["user"]);
  if (!isAdmin($user) && !isClassLeader($user, $user->classId)) {
    echo '{"error": "permission denied"}';
    return;
  }
}

function my_http_parse_cookies($raw_headers) {
  $pattern = "#Set-Cookie:\\s+(?<cookie>[^=]+=[^;]+)#m"; 

  preg_match_all($pattern, $raw_headers, $matches);
  $cookies = array();
  foreach($matches[1] as $item) {
    parse_str($item, $cookie);
    $cookies = array_merge($cookies, $cookie);
  }

  return $cookies;
}

$ch = null;
try {
	$ch = curl_init();

  if (FALSE === $ch) {
  	exit();
  }

  curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
  curl_setopt($ch, CURLOPT_HEADER, 1);
  curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
  curl_setopt($ch, CURLOPT_TIMEOUT, 60);
  
  // All cookies with name like 'PROXY_xx' are from the proxied server.
  $proxy_prefix = "PROXY_";
    
  $cookie_str = "";
  foreach ($_COOKIE as $key => $value) {
  	if (strpos($key, $proxy_prefix) !== 0) continue;
    $cookie_str =
        $cookie_str . substr($key, strlen($proxy_prefix)) . "=" . $value . ";";
  }

  curl_setopt($ch, CURLOPT_COOKIE, $cookie_str);

  $url = null;
  if ($_SERVER ["REQUEST_METHOD"] == "GET") {
    $url = $_GET['url'];
  } else if ($_SERVER ["REQUEST_METHOD"] == "POST") {
  	$url = $_POST['url'];
    curl_setopt($ch, CURLOPT_POST, 1);
  	curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($_POST));
  } elseif ($_SERVER ["REQUEST_METHOD"] == "DELETE") {
  }

  if (!$url) {
  	curl_close($ch);
  	exit();
  }

  $url = str_replace("zbServiceUrl", $config->zbServiceUrl, $url);
  curl_setopt($ch, CURLOPT_URL, $url);
  curl_setopt($ch, CURLOPT_USERAGENT, $_SERVER['HTTP_USER_AGENT']);

  session_write_close();
  $response = curl_exec($ch);
  session_start();

  // Parse header to get cookies.
  $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
  curl_close($ch);
  $ch = null;

  $header = substr($response, 0, $header_size);
  $body = substr($response, $header_size);
  
  $cookies = my_http_parse_cookies($header);

  // Pass cookies to the client with a 'PROXY_' prefix in their name.
  foreach ($cookies as $key => $value) {
  	setcookie('PROXY_' . $key, $value);
  }
  
  echo $body;
} catch(Exception $e) {
  if ($ch) {
    curl_close($ch);
  }

  echo sprintf("Curl failed with error #%d: %s",
      $e->getCode(), $e->getMessage());
}
?>
