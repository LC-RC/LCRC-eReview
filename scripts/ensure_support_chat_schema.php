<?php
/**
 * Ensure support-chat schema (migration 015) exists.
 *
 * Usage (CLI):
 *   php scripts/ensure_support_chat_schema.php
 *
 * Applies migrations/015_support_chat_rag_and_ticketing.sql when core chat
 * tables are missing. Safe to re-run (CREATE TABLE IF NOT EXISTS).
 *
 * For full chat UX (AI v2 fields, CSAT), also apply via MySQL client:
 *   migrations/016_support_chat_ai_v2.sql
 *   migrations/017_support_chat_ux_analytics.sql
 *
 * Web/request paths do NOT run this automatically.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run from CLI only.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/includes/chat_support_helpers.php';

if (ereview_chat_tables_ready($conn)) {
    echo "support_chat: ok (already installed)\n";
    exit(0);
}

$path = dirname(__DIR__) . '/migrations/015_support_chat_rag_and_ticketing.sql';
if (!is_file($path)) {
    fwrite(STDERR, "Migration file missing: migrations/015_support_chat_rag_and_ticketing.sql\n");
    exit(1);
}

$sql = file_get_contents($path);
if ($sql === false || trim($sql) === '') {
    fwrite(STDERR, "Could not read migration SQL.\n");
    exit(1);
}

// Connection already selects the app DB from db.local.php.
$sql = preg_replace('/^\s*USE\s+`?[^`;]+`?\s*;\s*/im', '', $sql);

if (!mysqli_multi_query($conn, $sql)) {
    fwrite(STDERR, 'Migration failed: ' . mysqli_error($conn) . "\n");
    exit(1);
}

do {
    if ($result = mysqli_store_result($conn)) {
        mysqli_free_result($result);
    }
} while (mysqli_more_results($conn) && mysqli_next_result($conn));

if (mysqli_errno($conn)) {
    fwrite(STDERR, 'Migration error: ' . mysqli_error($conn) . "\n");
    exit(1);
}

$ok = ereview_chat_tables_ready($conn);
echo $ok
    ? "support_chat: ok (migration 015 applied)\n"
    : "support_chat: missing objects after migration — inspect DB privileges/errors.\n";
exit($ok ? 0 : 2);
