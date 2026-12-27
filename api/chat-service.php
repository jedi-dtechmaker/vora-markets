<?php
declare(strict_types=1);

final class VoraChatError extends RuntimeException {
    public function __construct(string $message, public readonly int $httpStatus = 400) { parent::__construct($message); }
}

/** Return real conversations in most-recent order for one account. */
function vora_chat_list(PDO $db, int $accountId): array {
    $stmt = $db->prepare("SELECT c.id,c.customer_id,c.seller_id,c.store_id,s.name AS store_name,s.slug AS store_slug,
        a.full_name AS customer_name, UNIX_TIMESTAMP(c.updated_at) AS updated_ts,
        m.id AS last_id,m.sender_id AS last_sender_id,m.body AS last_body,UNIX_TIMESTAMP(m.created_at) AS last_ts,
        (SELECT COUNT(*) FROM commerce_chat_messages u WHERE u.conversation_id=c.id AND u.sender_id<>?
          AND u.id>CASE WHEN c.customer_id=? THEN c.customer_read_id ELSE c.seller_read_id END) AS unread_count
      FROM commerce_chat_conversations c
      JOIN commerce_stores s ON s.id=c.store_id
      JOIN commerce_accounts a ON a.id=c.customer_id
      LEFT JOIN commerce_chat_messages m ON m.id=(SELECT MAX(x.id) FROM commerce_chat_messages x WHERE x.conversation_id=c.id)
      WHERE (c.customer_id=? OR c.seller_id=?) AND (c.customer_id=? OR m.id IS NOT NULL)
      ORDER BY c.updated_at DESC,c.id DESC");
    $stmt->execute([$accountId, $accountId, $accountId, $accountId, $accountId]);
    return array_map(static function (array $row) use ($accountId): array {
        return [
            'id' => (int)$row['id'],
            'title' => (int)$row['customer_id'] === $accountId ? $row['store_name'] : $row['customer_name'],
            'store' => ['name' => $row['store_name'], 'slug' => $row['store_slug']],
            'updated_at' => (int)$row['updated_ts'] * 1000,
            'unread' => (int)$row['unread_count'],
            'last_message' => $row['last_id'] === null ? null : [
                'text' => $row['last_body'], 'time' => (int)$row['last_ts'] * 1000,
                'mine' => (int)$row['last_sender_id'] === $accountId,
            ],
        ];
    }, $stmt->fetchAll());
}

function vora_chat_member(PDO $db, int $conversationId, int $accountId): array {
    $stmt = $db->prepare('SELECT id,customer_id,seller_id,customer_read_id,seller_read_id FROM commerce_chat_conversations WHERE id=? AND (customer_id=? OR seller_id=?)');
    $stmt->execute([$conversationId, $accountId, $accountId]);
    $conversation = $stmt->fetch();
    if (!$conversation) throw new VoraChatError('Conversation not found.', 404);
    return $conversation;
}

function vora_chat_start(PDO $db, int $accountId, string $storeSlug): int {
    if ($storeSlug === '' || strlen($storeSlug) > 160) throw new VoraChatError('Choose a store to message.', 422);
    $stmt = $db->prepare("SELECT s.id,o.account_id AS seller_id FROM commerce_stores s JOIN seller_store_ownership o ON o.store_id=s.id WHERE s.slug=? AND s.status='active' LIMIT 1");
    $stmt->execute([$storeSlug]);
    $store = $stmt->fetch();
    if (!$store) throw new VoraChatError('This store is not accepting messages yet.', 404);
    if ((int)$store['seller_id'] === $accountId) throw new VoraChatError('You cannot message your own store.', 422);
    $stmt = $db->prepare('INSERT INTO commerce_chat_conversations (store_id,customer_id,seller_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
    $stmt->execute([(int)$store['id'], $accountId, (int)$store['seller_id']]);
    return (int)$db->lastInsertId();
}

function vora_chat_messages(PDO $db, int $conversationId, int $accountId, ?int $before = null): array {
    $conversation = vora_chat_member($db, $conversationId, $accountId);
    $sql = 'SELECT id,sender_id,body,UNIX_TIMESTAMP(created_at) AS created_ts FROM commerce_chat_messages WHERE conversation_id=?';
    $params = [$conversationId];
    if ($before !== null) { $sql .= ' AND id<?'; $params[] = $before; }
    $stmt = $db->prepare($sql.' ORDER BY id DESC LIMIT 51');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $hasMore = count($rows) > 50;
    if ($hasMore) array_pop($rows);
    $peerRead = (int)$conversation['customer_id'] === $accountId ? (int)$conversation['seller_read_id'] : (int)$conversation['customer_read_id'];
    return [
        'messages' => array_map(static function (array $row) use ($accountId, $peerRead): array {
            $mine = (int)$row['sender_id'] === $accountId;
            return ['id' => (int)$row['id'], 'text' => $row['body'], 'time' => (int)$row['created_ts'] * 1000, 'mine' => $mine, 'read' => $mine && (int)$row['id'] <= $peerRead];
        }, array_reverse($rows)),
        'has_more' => $hasMore,
    ];
}

function vora_chat_send(PDO $db, int $conversationId, int $accountId, mixed $value): int {
    $conversation = vora_chat_member($db, $conversationId, $accountId);
    if (!is_string($value) || strlen($value) > 8000 || !preg_match('//u', $value)) throw new VoraChatError('Enter a message of up to 2,000 characters.', 422);
    $body = trim(str_replace(["\r\n", "\r"], "\n", $value));
    $length = preg_match_all('/./us', $body);
    if ($body === '' || $length === false || $length > 2000) throw new VoraChatError('Enter a message of up to 2,000 characters.', 422);
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO commerce_chat_messages (conversation_id,sender_id,body) VALUES (?,?,?)');
        $stmt->execute([$conversationId, $accountId, $body]);
        $messageId = (int)$db->lastInsertId();
        $column = (int)$conversation['customer_id'] === $accountId ? 'customer_read_id' : 'seller_read_id';
        $stmt = $db->prepare("UPDATE commerce_chat_conversations SET updated_at=CURRENT_TIMESTAMP,$column=GREATEST($column,?) WHERE id=?");
        $stmt->execute([$messageId, $conversationId]);
        $db->commit();
        return $messageId;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function vora_chat_read(PDO $db, int $conversationId, int $accountId, int $through): void {
    $conversation = vora_chat_member($db, $conversationId, $accountId);
    $stmt = $db->prepare('SELECT COALESCE(MAX(id),0) FROM commerce_chat_messages WHERE conversation_id=? AND id<=?');
    $stmt->execute([$conversationId, $through]);
    $messageId = (int)$stmt->fetchColumn();
    $column = (int)$conversation['customer_id'] === $accountId ? 'customer_read_id' : 'seller_read_id';
    $stmt = $db->prepare("UPDATE commerce_chat_conversations SET $column=GREATEST($column,?) WHERE id=?");
    $stmt->execute([$messageId, $conversationId]);
}
