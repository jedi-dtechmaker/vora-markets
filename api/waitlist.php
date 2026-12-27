<?php
declare(strict_types=1); require __DIR__.'/db.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); vora_json(405,['error'=>'Method not allowed.']); }
try {
  if (!vora_waitlist_enabled()) vora_json(403,['error'=>'Waitlist signup is currently closed.']);
  $input=vora_input(); $name=vora_text($input['full_name']??'',150); $email=strtolower(vora_text($input['email']??'',254)); $category=vora_text($input['category']??'',60); $country=vora_text($input['country']??'',100); $business=vora_text($input['business_name']??'',150);
  if ($name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($category,['Business owner','Online seller','Supplier or vendor','Shopper','Developer','Other'],true) || $country==='') vora_json(400,['error'=>'Please check your details and try again.']);
  $stmt=vora_db()->prepare('INSERT INTO waitlist_signups (full_name,email,category,country,business_name,ip_hash,user_agent) VALUES (:name,:email,:category,:country,:business,:ip_hash,:user_agent)');
  $stmt->execute([':name'=>$name,':email'=>$email,':category'=>$category,':country'=>$country,':business'=>$business!==''?$business:null,':ip_hash'=>vora_ip_hash(),':user_agent'=>substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500)]);
  vora_json(200,['success'=>true]);
} catch (PDOException $e) { if ((int)($e->errorInfo[1]??0)===1062) vora_json(200,['success'=>true]); error_log('Vora Market waitlist DB error: '.$e->getMessage()); vora_json(500,['error'=>'We couldn’t complete your signup. Please try again.']); }
catch (Throwable $e) { error_log('Vora Market waitlist error: '.$e->getMessage()); vora_json(503,['error'=>'Waitlist signup is not available just yet. Please check back soon.']); }
