<?php
// Proxy a Supabase - evita bloqueo DNS en RD
$SUPABASE_URL = 'https://ocnztzrtzjpfqckqrzkq.supabase.co';

// CORS headers en TODAS las respuestas
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: *');
header('Access-Control-Expose-Headers: Content-Range, X-Total-Count, Content-Length, Content-Type');
header('Access-Control-Max-Age: 86400');

// CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Construir URL destino
// Cuando viene via ErrorDocument 404, la URL original esta en REDIRECT_URL
$path = $_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'];
$query = $_SERVER['REDIRECT_QUERY_STRING'] ?? $_SERVER['QUERY_STRING'] ?? '';
$path = preg_replace('#^/(index|proxy)\.php#', '', $path);
if (empty($path)) $path = '/';
if (!empty($query)) $path .= '?' . $query;

$targetUrl = $SUPABASE_URL . $path;

// Recoger headers del request original
$headers = [];
foreach (getallheaders() as $name => $value) {
    $lower = strtolower($name);
    if (in_array($lower, ['host', 'connection', 'origin', 'referer', 'accept-encoding'])) continue;
    $headers[] = "$name: $value";
}
$headers[] = "Host: ocnztzrtzjpfqckqrzkq.supabase.co";

// Configurar cURL
$ch = curl_init($targetUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_HEADER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

// Metodo y body
$method = $_SERVER['REQUEST_METHOD'];
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

if (in_array($method, ['POST', 'PUT', 'PATCH'])) {
    $body = file_get_contents('php://input');
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
}

// Ejecutar
$response = curl_exec($ch);

if (curl_errno($ch)) {
    http_response_code(502);
    echo json_encode(['error' => 'Proxy error: ' . curl_error($ch)]);
    curl_close($ch);
    exit;
}

$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$responseHeaders = substr($response, 0, $headerSize);
$responseBody = substr($response, $headerSize);
curl_close($ch);

// Forzar status code real de Supabase (sobreescribe el 404 de ErrorDocument)
header("HTTP/1.1 $httpCode", true, $httpCode);

// Reenviar headers de Supabase (excepto los que causan conflicto)
$skipHeaders = ['transfer-encoding', 'connection', 'keep-alive', 'access-control-', 'http/'];
foreach (explode("\r\n", $responseHeaders) as $line) {
    if (empty($line) || strpos($line, ':') === false) continue;
    $lower = strtolower($line);
    $skip = false;
    foreach ($skipHeaders as $s) {
        if (strpos($lower, $s) === 0) { $skip = true; break; }
    }
    if (!$skip) {
        header($line, false);
    }
}

echo $responseBody;
?>
