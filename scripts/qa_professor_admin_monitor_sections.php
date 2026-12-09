<?php
/**
 * Monitoring section labels for delegated Teachers.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/examination_monitor_helpers.php';
require_once dirname(__DIR__) . '/examination/includes/diagnostic_exam_helpers.php';

$fails = [];
$passes = 0;

function monitor_section_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

$assigned = ['Section A'];
$schoolB = ['Section B'];
$audience = ['Section A', 'Section B'];
$roster = ['Section A'];

$teacherLabels = examination_monitor_college_section_option_labels(true, $audience, $roster, $assigned);
monitor_section_check($fails, $passes, 'a teacher assigned to Section A does not see a School B section label', $teacherLabels === ['Section A'] && !in_array('Section B', $teacherLabels, true));
monitor_section_check($fails, $passes, 'a teacher sees only assigned section labels from the authorized roster', examination_monitor_college_section_option_labels(true, $audience, ['Section A', 'Section B'], $assigned) === ['Section A']);
monitor_section_check($fails, $passes, 'a teacher with no authorized roster section does not inherit the examination audience', examination_monitor_college_section_option_labels(true, $schoolB, [], $assigned) === []);

$fullLabels = examination_monitor_college_section_option_labels(false, $audience, ['Section A'], $assigned);
sort($fullLabels);
$expectedFull = ['Section A', 'Section B'];
sort($expectedFull);
monitor_section_check($fails, $passes, 'a full account still sees every examination section label', $fullLabels === $expectedFull);
$legacyLabels = examination_monitor_college_section_option_labels(false, $audience, [], []);
sort($legacyLabels);
monitor_section_check($fails, $passes, 'a legacy-full account still sees every examination section label', $legacyLabels === $expectedFull);

monitor_section_check($fails, $passes, 'a delegated diagnostic breakdown excludes an unassigned section', !diagnostic_exam_monitor_section_row_kept(true, 4, false));
monitor_section_check($fails, $passes, 'a delegated diagnostic breakdown excludes a zero-count section', !diagnostic_exam_monitor_section_row_kept(true, 0, true));
monitor_section_check($fails, $passes, 'a delegated diagnostic breakdown keeps an assigned section with authorized students', diagnostic_exam_monitor_section_row_kept(true, 2, true));
monitor_section_check($fails, $passes, 'a full diagnostic breakdown still keeps every examination section', diagnostic_exam_monitor_section_row_kept(false, 0, false));
monitor_section_check($fails, $passes, 'a legacy-full diagnostic breakdown still keeps every examination section', diagnostic_exam_monitor_section_row_kept(false, 0, false));

$monitor = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/examination_monitor_helpers.php');
$options = substr($monitor, (int) strpos($monitor, 'function examination_monitor_college_section_options('), 2200);
$diagnostic = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/diagnostic_exam_helpers.php');
$rowsStart = (int) strpos($diagnostic, 'function diagnostic_exam_monitor_section_rows(');
$rows = substr($diagnostic, $rowsStart, (int) strpos($diagnostic, 'function diagnostic_exam_monitor_subject_averages(') - $rowsStart);
monitor_section_check(
    $fails,
    $passes,
    'the regular dropdown uses the label decision and keeps audience labels for unrestricted accounts',
    str_contains($options, 'examination_monitor_college_section_option_labels')
    && str_contains($options, 'examination_load_assigned_sections')
    && str_contains($options, '!$delegatedScope')
);
monitor_section_check(
    $fails,
    $passes,
    'the diagnostic breakdown keeps scoped totals and applies the delegated row decision',
    str_contains($rows, 'professor_admin_restricted_user_scope_sql')
    && str_contains($rows, 'diagnostic_exam_monitor_section_row_kept')
    && str_contains($rows, 'diagnostic_exam_actor_assigned_section_names')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
