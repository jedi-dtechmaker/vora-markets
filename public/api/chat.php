<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
require __DIR__.'/chat-service.php';
vora_require_public_access();
session_start();
try { $user = vora_current_account(); } catch (Throwable $error) { error_log('Vora chat account error: '.$error->getMessage()); vora_json(503, ['error'=>'Chat is temporarily unavailable.']); }
if (!$user) vora_json(401, ['error'=>'Sign in to use chats.']);
$accountId = (int)$user['id'];
function vora_chat_positive_id(mixed $value): int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($id === false) throw new VoraChatError('Invalid conversation.', 422);
    return (int)$id;
}
try {
    $db = vora_db();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_GET['conversation'])) {
            $id = vora_chat_positive_id($_GET['conversation']);
            $before = isset($_GET['before']) ? vora_chat_positive_id($_GET['before']) : null;
            vora_json(200, vora_chat_messages($db, $id, $accountId, $before));
        }
        vora_json(200, ['conversations'=>vora_chat_list($db, $accountId)]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: GET, POST'); vora_json(405, ['error'=>'Method not allowed.']); }
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) vora_json(415, ['error'=>'JSON required.']);
    $input = vora_input();
    $action = $input['action'] ?? '';
    if ($action === 'start') {
        $slug = is_string($input['store'] ?? null) ? trim($input['store']) : '';
        $id = vora_chat_start($db, $accountId, $slug);
        $items = vora_chat_list($db, $accountId);
        foreach ($items as $item) if ($item['id'] === $id) vora_json(200, ['conversation'=>$item]);
        throw new VoraChatError('Conversation could not be opened.', 503);
    }
    $id = vora_chat_positive_id($input['conversation'] ?? null);
    if ($action === 'send') vora_json(201, ['id'=>vora_chat_send($db, $id, $accountId, $input['text'] ?? null)]);
    if ($action === 'read') { vora_chat_read($db, $id, $accountId, vora_chat_positive_id($input['through'] ?? null)); vora_json(200, ['ok'=>true]); }
    throw new VoraChatError('Invalid request.', 400);
} catch (VoraChatError $error) {
    vora_json($error->httpStatus, ['error'=>$error->getMessage()]);
} catch (Throwable $error) {
    error_log('Vora chat error: '.$error->getMessage());
    vora_json(503, ['error'=>'Chats are temporarily unavailable. Please try again.']);
}
