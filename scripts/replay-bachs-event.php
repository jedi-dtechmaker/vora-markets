<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../public/api/bachs-service.php';

try {
    $mode = $argv[1] ?? '';
    $eventId = $argv[2] ?? '';
    if (!in_array($mode, ['sandbox','live'], true)) throw new InvalidArgumentException('Use: php scripts/replay-bachs-event.php sandbox|live EVENT_ID');
    $result = vora_bachs_replay_event(vora_bachs_settings($mode), $eventId);
    echo 'Bachs queued '.$result['event_type']." for delivery. Check the wallet after the webhook is processed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Could not replay Bachs event: '.$error->getMessage()."\n");
    exit(1);
}
