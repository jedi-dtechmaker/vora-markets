<?php
declare(strict_types=1); require __DIR__.'/db.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); vora_json(405,['error'=>'Method not allowed.']); }
try { $input=vora_input(); $path=vora_text($input['path']??'/',255) ?: '/'; if ($path[0] !== '/') $path='/'.$path; $stmt=vora_db()->prepare('INSERT INTO site_visits (path,country,ip_hash,user_agent,referrer) VALUES (:path,:country,:ip_hash,:user_agent,:referrer)'); $stmt->execute([':path'=>$path,':country'=>vora_country(),':ip_hash'=>vora_ip_hash(),':user_agent'=>substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500),':referrer'=>vora_text($input['referrer']??'',500) ?: null]); vora_json(204,[]); }
catch (Throwable $e) { error_log('Vora Market analytics error: '.$e->getMessage()); vora_json(204,[]); }
