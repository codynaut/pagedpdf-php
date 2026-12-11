<?php
// A stand-in for api.pagedpdf.com, following the contract in pagedpdf.com/docs.
// Run by the HTTP tests with PHP's built-in server.

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

$problem = function (int $status, string $code, string $message, array $headers = []): void {
    http_response_code($status);
    header('Content-Type: application/json');
    foreach ($headers as $name => $value) {
        header("$name: $value");
    }
    echo json_encode(['error' => ['code' => $code, 'message' => $message]]);
};

if (! in_array($path, ['/v1/pdf', '/v1/usage'], true)) {
    return $problem(404, 'not_found', 'Not found.');
}
if ($auth !== 'Bearer good_key') {
    return $problem(401, 'unauthorized', 'Send your API key as: Authorization: Bearer YOUR_KEY');
}
if ($path === '/v1/usage') {
    header('Content-Type: application/json');
    echo json_encode(['month' => gmdate('Y-m'), 'used' => 12, 'limit' => 50]);
    return;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    return $problem(405, 'method_not_allowed', 'Use POST.', ['Allow' => 'POST']);
}

$body = json_decode(file_get_contents('php://input'), true);
if (! is_array($body) || ! is_string($body['html'] ?? null) || trim($body['html']) === '') {
    return $problem(400, 'invalid_request', 'html is required.');
}
$fields = ['html', 'base_url', 'format', 'landscape', 'margin', 'header', 'footer', 'javascript', 'table_fixes'];
if ($unknown = array_values(array_diff(array_keys($body), $fields))) {
    return $problem(400, 'invalid_request', "Unknown option: {$unknown[0]}.");
}
if (str_contains($body['html'], 'busy-once')) {
    $flag = sys_get_temp_dir().'/pagedpdf-stub-busy';
    if (! file_exists($flag)) {
        touch($flag);
        return $problem(503, 'busy', 'The render queue is full.', ['Retry-After' => '1']);
    }
    unlink($flag);
}

// Echo the request back inside the "PDF" so the test can see what arrived, plus bytes that break text handling.
$pdf = "%PDF-1.7\n".base64_encode(json_encode($body))."\n\x00\x01\xfe\xff%%EOF\n";
header('Content-Type: application/pdf');
header('X-PagedPDF-Pages: 2');
header('X-PagedPDF-Used: 13');
header('X-PagedPDF-Limit: 50');
header('X-PagedPDF-Render-Ms: 321');
$warnings = str_contains($body['html'], 'logo.png')
    ? [['code' => 'relative_url', 'url' => '/logo.png', 'message' => 'This relative URL has nothing to resolve against. Set base_url or use an absolute URL.']]
    : [];
header('X-PagedPDF-Warnings: '.json_encode($warnings));
header('X-PagedPDF-Warning-Count: '.count($warnings));
echo $pdf;
