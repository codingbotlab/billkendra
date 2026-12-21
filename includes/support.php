<?php
declare(strict_types=1);

/** Ticketing, feedback and plan-aware support helpers. */
function bk_support_schema(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS bk_support_tickets (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      request_type VARCHAR(20) NOT NULL DEFAULT 'support',
      category VARCHAR(60) NOT NULL DEFAULT 'general',
      subject VARCHAR(180) NOT NULL,
      plan_code VARCHAR(30) NOT NULL DEFAULT 'free',
      priority VARCHAR(20) NOT NULL DEFAULT 'standard',
      status VARCHAR(24) NOT NULL DEFAULT 'open',
      rating TINYINT UNSIGNED DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_support_queue(status,priority,updated_at),
      INDEX idx_support_user(user_id,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS bk_support_messages (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      ticket_id BIGINT UNSIGNED NOT NULL,
      sender_type VARCHAR(20) NOT NULL DEFAULT 'customer',
      sender_user_id BIGINT UNSIGNED DEFAULT NULL,
      sender_name VARCHAR(120) NOT NULL DEFAULT '',
      message MEDIUMTEXT NOT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_support_messages_ticket(ticket_id,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Track the latest admin message the customer has actually opened.
    $ticketColumns = [];
    $columnResult = $db->query("SHOW COLUMNS FROM bk_support_tickets");
    if ($columnResult) {
        while ($column = $columnResult->fetch_assoc()) $ticketColumns[(string)$column['Field']] = true;
        $columnResult->free();
    }
    if (!isset($ticketColumns['last_customer_read_message_id'])) {
        if ($db->query("ALTER TABLE bk_support_tickets ADD COLUMN last_customer_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0")) {
            // Existing replies predate unread tracking, so treat them as already seen.
            $db->query("UPDATE bk_support_tickets t SET last_customer_read_message_id=COALESCE((SELECT MAX(m.id) FROM bk_support_messages m WHERE m.ticket_id=t.id AND m.sender_type='admin'),0)");
        }
    }
    $db->query("CREATE TABLE IF NOT EXISTS bk_support_attachments (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      ticket_id BIGINT UNSIGNED NOT NULL,
      message_id BIGINT UNSIGNED NOT NULL,
      uploader_user_id BIGINT UNSIGNED NOT NULL,
      original_name VARCHAR(190) NOT NULL,
      stored_name VARCHAR(80) NOT NULL,
      mime_type VARCHAR(100) NOT NULL,
      size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_support_attachment_stored(stored_name),
      INDEX idx_support_attachment_message(message_id),
      INDEX idx_support_attachment_ticket(ticket_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Add support inclusions to existing plan records without overwriting admin-edited features.
    $required = [
      'free' => [
        'Help Centre & User Manual',
        'BillKendra Help Assistant',
        'Support Tickets & Feedback',
        'Standard Support Queue'
      ],
      'pro' => [
        'Help Centre & User Manual',
        'BillKendra Help Assistant',
        'Support Tickets & Feedback',
        'Priority Support Queue'
      ],
      'business' => [
        'Help Centre & User Manual',
        'BillKendra Help Assistant',
        'Support Tickets & Feedback',
        'Highest-Priority Support Queue'
      ]
    ];
    $result = $db->query("SELECT id,code,features_json FROM bk_plan_catalog WHERE code IN ('free','pro','business')");
    if ($result) {
        $update = $db->prepare("UPDATE bk_plan_catalog SET features_json=?,updated_at=NOW() WHERE id=?");
        if ($update) {
            while ($row = $result->fetch_assoc()) {
                $code = strtolower((string)$row['code']);
                if (!isset($required[$code])) continue;
                $features = json_decode((string)($row['features_json'] ?? '[]'), true);
                if (!is_array($features)) $features = [];
                $changed = false;
                $lower = array_map(static fn($v): string => strtolower(trim((string)$v)), $features);
                foreach ($required[$code] as $feature) {
                    if (!in_array(strtolower($feature), $lower, true)) {
                        $features[] = $feature;
                        $lower[] = strtolower($feature);
                        $changed = true;
                    }
                }
                if ($changed) {
                    $json = json_encode(array_values($features), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    $id = (int)$row['id'];
                    $update->bind_param('si', $json, $id);
                    $update->execute();
                }
            }
            $update->close();
        }
        $result->free();
    }
}

function bk_support_priority(string $planCode): array {
    $code = strtolower(trim($planCode));
    if ($code === 'business') return ['code'=>'high','label'=>'Highest priority'];
    if ($code === 'pro') return ['code'=>'priority','label'=>'Priority'];
    return ['code'=>'standard','label'=>'Standard'];
}

function bk_support_priority_label(string $priority): string {
    return match ($priority) {
        'high' => 'Highest priority',
        'priority' => 'Priority',
        default => 'Standard'
    };
}

/** Private upload directory is deliberately outside public_html. */
function bk_support_attachment_dir(): string {
    return dirname(__DIR__, 2) . '/private-support-uploads';
}

/** Return normalized, validated upload entries or a readable validation error. */
function bk_support_validate_uploads(array $files): array {
    $items = [];
    if (!isset($files['name'])) return ['items'=>[], 'error'=>null];
    $names = is_array($files['name']) ? $files['name'] : [$files['name']];
    $tmpNames = is_array($files['tmp_name'] ?? null) ? $files['tmp_name'] : [($files['tmp_name'] ?? '')];
    $sizes = is_array($files['size'] ?? null) ? $files['size'] : [($files['size'] ?? 0)];
    $errors = is_array($files['error'] ?? null) ? $files['error'] : [($files['error'] ?? UPLOAD_ERR_NO_FILE)];
    if (count($names) > 3) return ['items'=>[], 'error'=>'Attach up to 3 files only.'];
    $total = 0;
    foreach ($names as $index => $name) {
        $uploadError = (int)($errors[$index] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError === UPLOAD_ERR_NO_FILE) continue;
        if ($uploadError !== UPLOAD_ERR_OK) return ['items'=>[], 'error'=>'A file could not be uploaded. Please choose it again.'];
        $size = (int)($sizes[$index] ?? 0);
        if ($size < 1 || $size > 5 * 1024 * 1024) return ['items'=>[], 'error'=>'Each attachment must be smaller than 5 MB.'];
        $total += $size;
        if ($total > 10 * 1024 * 1024) return ['items'=>[], 'error'=>'The total attachment size must be 10 MB or less.'];
        $tmp = (string)($tmpNames[$index] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) return ['items'=>[], 'error'=>'The selected attachment could not be verified. Please choose it again.'];
        $original = basename(str_replace('\\', '/', (string)$name));
        $original = trim((string)preg_replace('/[^A-Za-z0-9._ -]/u', '_', $original));
        if ($original === '' || strlen($original) > 190) $original = 'attachment';
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $allowed = [
          'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png','image/x-png'],
          'webp'=>['image/webp'], 'pdf'=>['application/pdf'],
          'txt'=>['text/plain'], 'csv'=>['text/plain','text/csv','application/vnd.ms-excel','application/csv']
        ];
        if (!isset($allowed[$extension])) return ['items'=>[], 'error'=>'Allowed attachments: JPG, PNG, WEBP, PDF, TXT or CSV.'];
        if (!function_exists('finfo_open')) return ['items'=>[], 'error'=>'File type checking is unavailable on this server.'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
        if ($finfo) finfo_close($finfo);
        if (!in_array($mime, $allowed[$extension], true)) return ['items'=>[], 'error'=>'A selected file does not match its file type.'];
        $items[] = ['tmp_name'=>$tmp, 'original_name'=>$original, 'size'=>$size, 'mime_type'=>$mime];
    }
    return ['items'=>$items, 'error'=>null];
}

/** Store validated attachments and connect them to one support message. */
function bk_support_save_attachments(mysqli $db, int $ticketId, int $messageId, int $uploaderUserId, array $items): ?string {
    if (!$items) return null;
    $directory = bk_support_attachment_dir();
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
        return 'The message was saved, but the private attachment folder is not writable.';
    }
    $insert = $db->prepare("INSERT INTO bk_support_attachments (ticket_id,message_id,uploader_user_id,original_name,stored_name,mime_type,size_bytes) VALUES (?,?,?,?,?,?,?)");
    if (!$insert) return 'The message was saved, but attachment details could not be stored.';
    foreach ($items as $item) {
        $extension = strtolower(pathinfo((string)$item['original_name'], PATHINFO_EXTENSION));
        $stored = bin2hex(random_bytes(24)) . '.' . $extension;
        $target = $directory . DIRECTORY_SEPARATOR . $stored;
        if (!move_uploaded_file((string)$item['tmp_name'], $target)) {
            $insert->close();
            return 'The message was saved, but an attachment could not be moved to private storage.';
        }
        @chmod($target, 0640);
        $original = (string)$item['original_name'];
        $mime = (string)$item['mime_type'];
        $size = (int)$item['size'];
        $insert->bind_param('iiisssi', $ticketId, $messageId, $uploaderUserId, $original, $stored, $mime, $size);
        if (!$insert->execute()) {
            @unlink($target);
            $insert->close();
            return 'The message was saved, but an attachment record could not be stored.';
        }
    }
    $insert->close();
    return null;
}

/** Number of tickets containing at least one admin reply not yet opened by the customer. */
function bk_support_unread_count(mysqli $db, int $userId): int {
    $stmt = $db->prepare("SELECT COUNT(*) AS total FROM bk_support_tickets t WHERE t.user_id=? AND EXISTS (SELECT 1 FROM bk_support_messages m WHERE m.ticket_id=t.id AND m.sender_type='admin' AND m.id>t.last_customer_read_message_id)");
    if (!$stmt) return 0;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $count = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    return $count;
}

/** Mark only admin replies currently in the customer's inbox as read. */
function bk_support_mark_read(mysqli $db, int $userId): void {
    $stmt = $db->prepare("UPDATE bk_support_tickets t SET t.last_customer_read_message_id=COALESCE((SELECT MAX(m.id) FROM bk_support_messages m WHERE m.ticket_id=t.id AND m.sender_type='admin'),0) WHERE t.user_id=?");
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    }
}
