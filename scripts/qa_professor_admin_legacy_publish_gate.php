<?php
/**
 * Phase 3B batch 2.1: legacy publish/edit gates and unknown examination actions.
 * Source order and pure access decisions. No database connection.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function b21_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function b21_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function b21_state(string $mode, array $keys): array
{
    return [
        'mode' => $mode,
        'enabled' => true,
        'keys' => $keys,
        'resolved' => true,
    ];
}

function b21_denied(array $state, array $keys): bool
{
    foreach ($keys as $key) {
        if (!professor_admin_state_allows($state, $key)) {
            return true;
        }
    }
    return false;
}

$publishOnly = b21_state('delegated', ['examinations.publish']);
$editOnly = b21_state('delegated', ['examinations.edit']);
$both = b21_state('delegated', ['examinations.edit', 'examinations.publish']);
$neither = b21_state('delegated', []);
$full = b21_state('full', []);
$legacy = b21_state('legacy_full', []);
$unresolved = professor_admin_unresolved_account_state();

$publishRequest = professor_admin_legacy_exam_post_keys(false, true, false);
$unpublishRequest = professor_admin_legacy_exam_post_keys(false, false, true);
$questionOnly = professor_admin_legacy_exam_post_keys(false, false, false);
$keepPublished = professor_admin_legacy_exam_post_keys(false, true, true);
$newPublished = professor_admin_legacy_exam_post_keys(true, true, false);

b21_check($fails, $passes, 'question write always requires examinations.edit first', $publishRequest[0] === 'examinations.edit'
    && $unpublishRequest[0] === 'examinations.edit'
    && $questionOnly === ['examinations.edit']
    && $keepPublished === ['examinations.edit']);
b21_check($fails, $passes, 'publication and unpublication also require examinations.publish', $publishRequest === ['examinations.edit', 'examinations.publish']
    && $unpublishRequest === ['examinations.edit', 'examinations.publish']);
b21_check($fails, $passes, 'new published exam requires create, edit, and publish', $newPublished === ['examinations.edit', 'examinations.create', 'examinations.publish']);

b21_check($fails, $passes, 'publish-only account is denied before a question write', b21_denied($publishOnly, $publishRequest)
    && b21_denied($publishOnly, $unpublishRequest)
    && b21_denied($publishOnly, $questionOnly)
    && b21_denied($publishOnly, $newPublished)
    && !professor_admin_state_allows($publishOnly, 'examinations.edit'));
b21_check($fails, $passes, 'delegated edit key cannot publish, unpublish, or write questions', b21_denied($editOnly, $publishRequest)
    && b21_denied($editOnly, $unpublishRequest)
    && b21_denied($editOnly, $questionOnly)
    && !professor_admin_state_allows($editOnly, 'examinations.edit')
    && !professor_admin_state_allows($editOnly, 'examinations.publish'));
b21_check($fails, $passes, 'delegated edit and publish keys still cannot publish or write questions', b21_denied($both, $publishRequest)
    && b21_denied($both, $unpublishRequest)
    && b21_denied($both, $questionOnly)
    && b21_denied($both, $newPublished)
    && !professor_admin_state_allows($both, 'examinations.edit')
    && !professor_admin_state_allows($both, 'examinations.publish')
    && professor_admin_state_allows($full, 'examinations.publish')
    && professor_admin_state_allows($legacy, 'examinations.edit'));
b21_check($fails, $passes, 'neither permission is denied', b21_denied($neither, $publishRequest)
    && b21_denied($neither, $questionOnly)
    && b21_denied($neither, $newPublished));
b21_check($fails, $passes, 'full and legacy-full still pass every legacy save', !b21_denied($full, $publishRequest)
    && !b21_denied($full, $newPublished)
    && !b21_denied($legacy, $publishRequest)
    && !b21_denied($legacy, $newPublished));
b21_check($fails, $passes, 'unresolved account state stays denied', b21_denied($unresolved, $questionOnly)
    && b21_denied($unresolved, $publishRequest)
    && b21_denied($unresolved, $newPublished));

foreach ([false, true] as $isNew) {
    foreach ([false, true] as $requestPublished) {
        foreach ([false, true] as $currentlyPublished) {
            $keys = professor_admin_legacy_exam_post_keys($isNew, $requestPublished, $currentlyPublished);
            $label = ($isNew ? 'new' : 'existing') . ' '
                . ($requestPublished ? 'published' : 'unpublished') . ' from '
                . ($currentlyPublished ? 'published' : 'unpublished');
            $expectsPublish = $requestPublished !== $currentlyPublished;
            b21_check(
                $fails,
                $passes,
                'key order stays edit, create, publish for ' . $label,
                $keys[0] === 'examinations.edit'
                && in_array('examinations.create', $keys, true) === $isNew
                && in_array('examinations.publish', $keys, true) === $expectsPublish
                && !professor_admin_state_allows($publishOnly, $keys[0])
            );
        }
    }
}

function b21_gate_before_writes(string $relative, array $writes): bool
{
    $src = b21_src($relative);
    $gate = strpos($src, 'professor_admin_legacy_exam_post_keys(');
    if ($gate === false) {
        return false;
    }
    $edit = strpos($src, "professor_admin_require(\$conn, 'examinations.edit')", $gate);
    $publish = strpos($src, "professor_admin_require(\$conn, 'examinations.publish')", $gate);
    if ($edit === false || $publish === false || $edit < $gate || $publish < $gate) {
        return false;
    }
    $exclusive = "if (!empty(\$_POST['is_published'])) {\n        professor_admin_require(\$conn, 'examinations.publish');";
    if (str_contains($src, $exclusive)) {
        return false;
    }
    foreach ($writes as $write) {
        $at = strpos($src, $write);
        if ($at === false || $publish > $at || $edit > $at) {
            return false;
        }
    }
    return true;
}

b21_check(
    $fails,
    $passes,
    'regular legacy editor checks edit and publish before any exam or question write',
    b21_gate_before_writes('examination/professor/professor_exam_edit_legacy.php', [
        'mysqli_begin_transaction($conn)',
        'INSERT INTO college_exams',
        'UPDATE college_exams',
        'DELETE FROM college_exam_questions',
        'INSERT INTO college_exam_questions',
    ])
);
b21_check(
    $fails,
    $passes,
    'diagnostic legacy editor checks edit and publish before any batch or question write',
    b21_gate_before_writes('examination/professor/professor_diagnostic_batch_edit_legacy.php', [
        'college_sections_ensure_schema($conn)',
        'INSERT INTO diagnostic_batches',
        'UPDATE diagnostic_batches',
        'DELETE FROM diagnostic_questions',
        'INSERT INTO diagnostic_questions',
    ])
);

$list = b21_src('examination/professor/professor_examinations.php');
$unknownAt = strpos($list, "\$_SESSION['examination_flash_error'] = 'Unknown action.';");
$unknownEnd = $unknownAt === false ? false : strpos($list, 'exit;', $unknownAt);
$unknownBlock = ($unknownAt === false || $unknownEnd === false) ? '' : substr($list, $unknownAt, $unknownEnd - $unknownAt);
$postEnd = strpos($list, "professor_admin_require(\$conn, 'examinations.view')");
b21_check($fails, $passes, 'unknown POST action is rejected', $unknownBlock !== ''
    && str_contains($unknownBlock, 'header(')
    && !str_contains($unknownBlock, 'professor_admin_require')
    && !str_contains($unknownBlock, 'examination_domain_')
    && !preg_match('/\b(INSERT|UPDATE|DELETE)\b/', $unknownBlock)
    && !str_contains($unknownBlock, 'mysqli_'));
b21_check($fails, $passes, 'unknown POST action is not authorized by examinations.view', $unknownAt !== false
    && $postEnd !== false
    && $unknownAt < $postEnd
    && !str_contains($unknownBlock, 'examinations.view'));
b21_check($fails, $passes, 'recognized examination actions keep their permission gates', str_contains($list, "professor_admin_require(\$conn, 'examinations.delete')")
    && str_contains($list, "professor_admin_require(\$conn, 'examinations.create')")
    && str_contains($list, "professor_admin_require(\$conn, 'examinations.view')"));

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
