<?php
declare(strict_types=1);
require __DIR__.'/auth.php';

vora_require_public_access();
// Files live outside the public document root and are served only as images.
$config = vora_config();
$directory = (string)($config['media_dir'] ?? dirname(__DIR__, 2).'/storage/uploads');
$types = ['jpg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'];
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    $id = $_GET['id'] ?? '';
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $id, $match)) vora_json(404, ['error'=>'Image not found.']);
    $path = $directory.'/'.$id;
    if (!is_file($path) || !is_readable($path)) vora_json(404, ['error'=>'Image not found.']);
    header('Content-Type: '.$types[$match[1]]);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Content-Length: '.filesize($path));
    readfile($path);
    exit;
}
if ($method !== 'POST') { header('Allow: GET, POST'); vora_json(405, ['error'=>'Method not allowed.']); }
session_set_cookie_params(['httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax', 'path'=>'/']);
session_start();
try { $user = vora_current_account(); } catch (Throwable $e) { error_log('Vora media session error: '.$e->getMessage()); vora_json(503, ['error'=>'Account service is unavailable.']); }
if (($user['role'] ?? '') !== 'seller') vora_json(403, ['error'=>'Please sign in to a seller account.']);
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 6 * 1024 * 1024) vora_json(413, ['error'=>'Choose an image no larger than 5 MB.']);
$file = $_FILES['image'] ?? null;
if (!$file || !is_array($file)) vora_json(422, ['error'=>'Choose an image to upload.']);
if (in_array($file['error'] ?? UPLOAD_ERR_NO_FILE, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file['size'] ?? 0) > 5 * 1024 * 1024) vora_json(422, ['error'=>'Choose an image no larger than 5 MB.']);
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) vora_json(422, ['error'=>'The image could not be uploaded. Please try again.']);
$info = @getimagesize($file['tmp_name']);
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
$extension = array_search($mime, $types, true);
if (!$info || !$extension || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) vora_json(422, ['error'=>'Choose a valid JPG, PNG or WebP image.']);
if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) { error_log('Vora media: cannot create upload directory.'); vora_json(503, ['error'=>'Image uploads are unavailable. Please try again later.']); }
$id = bin2hex(random_bytes(16)).'.'.$extension;
if (!move_uploaded_file($file['tmp_name'], $directory.'/'.$id)) { error_log('Vora media: cannot save uploaded image.'); vora_json(503, ['error'=>'Image uploads are unavailable. Please try again later.']); }
chmod($directory.'/'.$id, 0640);
vora_json(201, ['url'=>'/api/media?id='.$id]);
