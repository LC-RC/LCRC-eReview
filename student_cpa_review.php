<?php
// My CPA Review now lives in the profile page. Keep old links working.
require_once 'auth.php';
requireRole('student');

header('Location: student_profile#ereProfSectionCpaReview');
exit;
