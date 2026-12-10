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
$audience = ['Section A', 'Section B'];

$teacher = examination_monitor_college_section_options_for_scope(true, $audience, true, $assigned, false);
monitor_section_check(
    $fails,
    $passes,
    'a teacher assigned to Section A does not see a School B section label',
    $teacher['options'] === ['Section A'] && $teacher['has_none'] === false
);
$teacherRoster = examination_monitor_college_section_options_for_scope(true, ['Section A', 'Section B'], false, $assigned, false);
monitor_section_check(
    $fails,
    $passes,
    'a teacher sees only assigned section labels',
    $teacherRoster['options'] === ['Section A'] && $teacherRoster['has_none'] === false
);
$outsideAudience = examination_monitor_college_section_options_for_scope(true, ['Section B'], false, $assigned, false);
monitor_section_check(
    $fails,
    $passes,
    'a teacher does not inherit an unassigned examination section',
    $outsideAudience['options'] === [] && $outsideAudience['has_none'] === false
);
$unresolvedLookup = examination_monitor_college_section_options_for_scope(true, $audience, true, null, true);
monitor_section_check(
    $fails,
    $passes,
    'an unresolved assignment lookup returns no section labels',
    $unresolvedLookup['options'] === [] && $unresolvedLookup['has_none'] === false
);
$authorizedBlank = examination_monitor_college_section_options_for_scope(true, $audience, true, $assigned, true);
monitor_section_check(
    $fails,
    $passes,
    'No Section remains only when an in-scope student has a blank section',
    $authorizedBlank['options'] === ['Section A'] && $authorizedBlank['has_none'] === true
);

$full = examination_monitor_college_section_options_for_scope(false, $audience, true, $assigned, false);
monitor_section_check(
    $fails,
    $passes,
    'a full account still sees every examination section label',
    $full['options'] === ['Section A', 'Section B'] && $full['has_none'] === true
);
$legacy = examination_monitor_college_section_options_for_scope(false, $audience, true, [], false);
monitor_section_check(
    $fails,
    $passes,
    'a legacy-full account still sees every examination section label',
    $legacy['options'] === ['Section A', 'Section B'] && $legacy['has_none'] === true
);

monitor_section_check($fails, $passes, 'a delegated diagnostic breakdown excludes an unassigned section', !diagnostic_exam_monitor_section_row_kept(true, 4, false));
monitor_section_check($fails, $passes, 'a delegated diagnostic breakdown excludes a zero-count section', !diagnostic_exam_monitor_section_row_kept(true, 0, true));
monitor_section_check($fails, $passes, 'a delegated diagnostic breakdown keeps an assigned section with authorized students', diagnostic_exam_monitor_section_row_kept(true, 2, true));
monitor_section_check($fails, $passes, 'a full diagnostic breakdown still keeps every examination section', diagnostic_exam_monitor_section_row_kept(false, 0, false));
monitor_section_check($fails, $passes, 'a legacy-full diagnostic breakdown still keeps every examination section', diagnostic_exam_monitor_section_row_kept(false, 0, false));

$monitor = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/examination_monitor_helpers.php');
$optionsStart = strpos($monitor, 'function examination_monitor_college_section_options(');
$optionsEnd = strpos($monitor, 'function examination_monitor_resolve_college_section_filter(');
$options = ($optionsStart !== false && $optionsEnd !== false) ? substr($monitor, $optionsStart, $optionsEnd - $optionsStart) : '';
$diagnostic = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/diagnostic_exam_helpers.php');
$rowsStart = (int) strpos($diagnostic, 'function diagnostic_exam_monitor_section_rows(');
$rows = substr($diagnostic, $rowsStart, (int) strpos($diagnostic, 'function diagnostic_exam_monitor_subject_averages(') - $rowsStart);
monitor_section_check(
    $fails,
    $passes,
    'the regular dropdown filters delegated labels and keeps audience labels for unrestricted accounts',
    str_contains($options, 'examination_monitor_college_section_options_for_scope')
    && str_contains($options, 'examination_load_assigned_sections')
    && str_contains($options, 'professor_admin_student_scope_restricted')
    && str_contains($options, 'diagnostic_exam_actor_assigned_section_names')
    && str_contains($options, 'examination_monitor_apply_professor_student_scope')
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
