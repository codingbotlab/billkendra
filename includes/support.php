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
