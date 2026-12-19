<?php
declare(strict_types=1);
function bk_email_otp_schema(mysqli $db): void {
 $db->query("CREATE TABLE IF NOT EXISTS bk_email_otps(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,email VARCHAR(190) NOT NULL,purpose VARCHAR(24) NOT NULL,otp_hash VARCHAR(255) NOT NULL,attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,expires_at DATETIME NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_email_otp(email,purpose,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function bk_send_email_otp(mysqli $db,string $email,string $purpose):array{
 bk_email_otp_schema($db);$email=strtolower(trim($email));if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($purpose,['register','reset'],true))return ['ok'=>false,'message'=>'Please enter a valid email address.'];
 $q=$db->prepare("SELECT created_at FROM bk_email_otps WHERE email=? AND purpose=? ORDER BY id DESC LIMIT 1");if($q){$q->bind_param('ss',$email,$purpose);$q->execute();$r=$q->get_result()->fetch_assoc();$q->close();if($r&&strtotime($r['created_at'])>time()-60)return ['ok'=>false,'message'=>'Please wait one minute before requesting another code.'];}
 $otp=(string)random_int(100000,999999);$hash=password_hash($otp,PASSWORD_DEFAULT);$d=$db->prepare("DELETE FROM bk_email_otps WHERE email=? AND purpose=?");if($d){$d->bind_param('ss',$email,$purpose);$d->execute();$d->close();}
 $i=$db->prepare("INSERT INTO bk_email_otps(email,purpose,otp_hash,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE))");if(!$i)return ['ok'=>false,'message'=>'Email verification is temporarily unavailable.'];$i->bind_param('sss',$email,$purpose,$hash);if(!$i->execute()){$i->close();return ['ok'=>false,'message'=>'Could not prepare email verification.'];}$i->close();
 $from=defined('BK_MAIL_FROM_EMAIL')?(string)BK_MAIL_FROM_EMAIL:'no-reply@billkendra.com';$subject=$purpose==='register'?'Verify your BillKendra email':'Your BillKendra password reset code';$verb=$purpose==='register'?'complete registration':'reset your password';$body="Your BillKendra verification code is: ".$otp."\n\nUse this code to ".$verb.". It expires in 10 minutes. If you did not request it, ignore this email."; $headers="From: BillKendra <".$from.">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
 if(!@mail($email,$subject,$body,$headers)){ $d=$db->prepare("DELETE FROM bk_email_otps WHERE email=? AND purpose=?");if($d){$d->bind_param('ss',$email,$purpose);$d->execute();$d->close();}return ['ok'=>false,'message'=>'Email could not be sent. Configure domain email delivery on Hostinger, then try again.'];}
 return ['ok'=>true,'message'=>'A 6-digit verification code has been sent to your email.'];
}
function bk_verify_email_otp(mysqli $db,string $email,string $purpose,string $otp):bool{
 bk_email_otp_schema($db);$q=$db->prepare("SELECT id,otp_hash,attempts FROM bk_email_otps WHERE email=? AND purpose=? AND expires_at>=NOW() ORDER BY id DESC LIMIT 1");if(!$q)return false;$q->bind_param('ss',$email,$purpose);$q->execute();$r=$q->get_result()->fetch_assoc();$q->close();if(!$r||(int)$r['attempts']>=5)return false;
 if(!password_verify($otp,(string)$r['otp_hash'])){$u=$db->prepare("UPDATE bk_email_otps SET attempts=attempts+1 WHERE id=?");if($u){$id=(int)$r['id'];$u->bind_param('i',$id);$u->execute();$u->close();}return false;}
 $d=$db->prepare("DELETE FROM bk_email_otps WHERE id=?");if($d){$id=(int)$r['id'];$d->bind_param('i',$id);$d->execute();$d->close();}return true;
}