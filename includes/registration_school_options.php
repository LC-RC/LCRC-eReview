<?php
/**
 * Registration school dropdown: merge preset schools, catalog, and distinct schools
 * from enrolled/reviewee students (users + pending_registrations).
 */

if (!function_exists('ereview_ensure_registration_school_catalog')) {
    function ereview_ensure_registration_school_catalog($conn): void {
        if (!$conn) {
            return;
        }
        @mysqli_query($conn, "
            CREATE TABLE IF NOT EXISTS `registration_school_catalog` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `school_name` VARCHAR(255) NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_school_name` (`school_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * @return string[]
     */
    function ereview_registration_school_presets(): array {
        return ['SLU', 'UB', 'BSU'];
    }

    /**
     * Drop section/year codes and other non-school labels that contain digits
     * (e.g. "4BSA", "4th Year | 4A3 | CCC").
     */
    function ereview_registration_school_is_displayable(string $name): bool {
        $t = trim($name);
        if ($t === '' || strcasecmp($t, 'Other') === 0) {
            return false;
        }
        if (preg_match('/\d/u', $t)) {
            return false;
        }
        return true;
    }

    /**
     * Path to the curated school list. Edit this file to change registration options.
     */
    function ereview_registration_school_seed_path(): string {
        return dirname(__DIR__) . '/data/registration_schools.txt';
    }

    /**
     * Baseline school names from data/registration_schools.txt (source of truth).
     *
     * @return array<int,string>
     */
    function ereview_registration_school_seed_list(): array {
        static $cached = null;
        static $cachedMtime = null;
        $path = ereview_registration_school_seed_path();
        $mtime = is_file($path) ? (@filemtime($path) ?: 0) : 0;
        if (is_array($cached) && $cachedMtime === $mtime) {
            return $cached;
        }
        $cachedMtime = $mtime;
        if (!is_file($path)) {
            $cached = [];
            return $cached;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            $cached = [];
            return $cached;
        }
        $names = [];
        foreach ($lines as $line) {
            $t = trim((string) $line);
            if ($t === '' || str_starts_with($t, '#')) {
                continue;
            }
            if (!ereview_registration_school_is_displayable($t)) {
                continue;
            }
            $names[] = $t;
        }
        $cached = ereview_registration_school_merge_unique($names);
        return $cached;
    }

    /**
     * Keep registration_school_catalog aligned with the curated text file.
     * Adds missing seed names and removes digit/junk labels. Does not delete
     * extra legitimate schools that students added via "Other".
     */
    function ereview_registration_school_catalog_seed($conn): void {
        if (!$conn) {
            return;
        }
        ereview_ensure_registration_school_catalog($conn);

        // Drop numbered / section-code junk from the catalog table.
        @mysqli_query(
            $conn,
            "DELETE FROM registration_school_catalog
             WHERE school_name REGEXP '[0-9]'
                OR TRIM(school_name) = ''
                OR LOWER(TRIM(school_name)) = 'other'"
        );

        $seed = ereview_registration_school_seed_list();
        if ($seed === []) {
            return;
        }

        // Case-insensitive map of seed names → canonical spelling from the file.
        $seedMap = [];
        foreach ($seed as $name) {
            $seedMap[mb_strtolower($name, 'UTF-8')] = $name;
        }

        // Rewrite catalog spellings that match a seed name case-insensitively.
        $res = @mysqli_query($conn, 'SELECT id, school_name FROM registration_school_catalog');
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $id = (int) ($row['id'] ?? 0);
                $existing = trim((string) ($row['school_name'] ?? ''));
                if ($id <= 0 || $existing === '') {
                    continue;
                }
                $lk = mb_strtolower($existing, 'UTF-8');
                if (!isset($seedMap[$lk])) {
                    continue;
                }
                $canonical = $seedMap[$lk];
                if ($canonical === $existing) {
                    continue;
                }
                $upd = mysqli_prepare($conn, 'UPDATE registration_school_catalog SET school_name = ? WHERE id = ?');
                if ($upd) {
                    mysqli_stmt_bind_param($upd, 'si', $canonical, $id);
                    @mysqli_stmt_execute($upd);
                    mysqli_stmt_close($upd);
                }
            }
            mysqli_free_result($res);
        }

        $stmt = @mysqli_prepare($conn, 'INSERT IGNORE INTO registration_school_catalog (school_name) VALUES (?)');
        if (!$stmt) {
            return;
        }
        foreach ($seed as $name) {
            mysqli_stmt_bind_param($stmt, 's', $name);
            mysqli_stmt_execute($stmt);
        }
        mysqli_stmt_close($stmt);
    }

    /**
     * Case-insensitive unique merge of school display names.
     *
     * @param array<int,string> $names
     * @return array<int,string>
     */
    function ereview_registration_school_merge_unique(array $names): array {
        $seen = [];
        $out = [];
        foreach ($names as $n) {
            $t = trim((string) $n);
            if (!ereview_registration_school_is_displayable($t)) {
                continue;
            }
            $k = mb_strtolower($t, 'UTF-8');
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = $t;
        }
        return $out;
    }

    /**
     * Distinct schools from student reviewee rows (same source as admin student list).
     *
     * @return array<int,string>
     */
    function ereview_registration_school_collect_from_students($conn): array {
        $names = [];
        $hasUsers = @mysqli_query($conn, "SHOW TABLES LIKE 'users'");
        if (!$hasUsers || !mysqli_fetch_row($hasUsers)) {
            return $names;
        }
        $res = @mysqli_query($conn, "
            SELECT DISTINCT TRIM(school) AS nm FROM users
            WHERE role = 'student' AND school IS NOT NULL AND TRIM(school) <> '' AND TRIM(school) <> 'Other'
        ");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                if (!empty($row['nm'])) {
                    $names[] = (string) $row['nm'];
                }
            }
        }
        $res2 = @mysqli_query($conn, "
            SELECT DISTINCT TRIM(school_other) AS nm FROM users
            WHERE role = 'student' AND school = 'Other'
              AND school_other IS NOT NULL AND TRIM(school_other) <> ''
        ");
        if ($res2) {
            while ($row = mysqli_fetch_assoc($res2)) {
                if (!empty($row['nm'])) {
                    $names[] = (string) $row['nm'];
                }
            }
        }
        $pr = @mysqli_query($conn, "SHOW TABLES LIKE 'pending_registrations'");
        if ($pr && mysqli_fetch_row($pr)) {
            $res3 = @mysqli_query($conn, "
                SELECT DISTINCT TRIM(school) AS nm FROM pending_registrations
                WHERE school IS NOT NULL AND TRIM(school) <> '' AND TRIM(school) <> 'Other'
            ");
            if ($res3) {
                while ($row = mysqli_fetch_assoc($res3)) {
                    if (!empty($row['nm'])) {
                        $names[] = (string) $row['nm'];
                    }
                }
            }
            $res4 = @mysqli_query($conn, "
                SELECT DISTINCT TRIM(school_other) AS nm FROM pending_registrations
                WHERE school = 'Other' AND school_other IS NOT NULL AND TRIM(school_other) <> ''
            ");
            if ($res4) {
                while ($row = mysqli_fetch_assoc($res4)) {
                    if (!empty($row['nm'])) {
                        $names[] = (string) $row['nm'];
                    }
                }
            }
        }
        return ereview_registration_school_merge_unique($names);
    }

    /**
     * @return array<int,string>
     */
    function ereview_registration_school_collect_from_catalog($conn): array {
        $names = [];
        ereview_ensure_registration_school_catalog($conn);
        $res = @mysqli_query($conn, 'SELECT school_name FROM registration_school_catalog ORDER BY school_name ASC');
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                if (!empty($row['school_name'])) {
                    $names[] = trim((string) $row['school_name']);
                }
            }
        }
        return ereview_registration_school_merge_unique($names);
    }

    /**
     * Full ordered list for <select>: presets first, then rest A-Z, then "Other".
     *
     * @return array<int,string>
     */
    function ereview_get_registration_school_dropdown_options($conn): array {
        ereview_registration_school_catalog_seed($conn);
        $presets = ereview_registration_school_presets();
        // Curated file is the source of truth for labels/casing/removals.
        // Student "Other" values may still appear if they pass the display filter.
        $fromSeed = ereview_registration_school_seed_list();
        $fromDb = ereview_registration_school_collect_from_students($conn);
        $merged = ereview_registration_school_merge_unique(array_merge($fromSeed, $fromDb));

        $presetSet = [];
        foreach ($presets as $p) {
            $presetSet[mb_strtolower($p, 'UTF-8')] = $p;
        }

        $orderedPresets = [];
        foreach ($presets as $p) {
            $orderedPresets[] = $p;
        }

        $extras = [];
        foreach ($merged as $name) {
            $lk = mb_strtolower($name, 'UTF-8');
            if (isset($presetSet[$lk])) {
                continue;
            }
            $extras[] = $name;
        }
        sort($extras, SORT_NATURAL | SORT_FLAG_CASE);

        $out = array_merge($orderedPresets, $extras);
        $out = ereview_registration_school_merge_unique($out);
        $out[] = 'Other';
        return $out;
    }

    /**
     * Persist a school label so future registrants see it in the dropdown immediately.
     */
    function ereview_registration_school_catalog_save($conn, string $school, ?string $school_other): void {
        ereview_ensure_registration_school_catalog($conn);
        $label = '';
        if ($school === 'Other') {
            $label = trim((string) $school_other);
        } else {
            $label = trim($school);
        }
        if (!ereview_registration_school_is_displayable($label)) {
            return;
        }
        $stmt = @mysqli_prepare($conn, 'INSERT IGNORE INTO registration_school_catalog (school_name) VALUES (?)');
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $label);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    /**
     * Validate submitted school against current allowed dropdown values.
     */
    function ereview_registration_school_is_submitted_value_allowed($conn, string $school, ?string $school_other): bool {
        $school = trim($school);
        if ($school === '') {
            return false;
        }
        $allowed = ereview_get_registration_school_dropdown_options($conn);
        $allowedMap = [];
        foreach ($allowed as $a) {
            $allowedMap[mb_strtolower(trim($a), 'UTF-8')] = true;
        }
        if ($school === 'Other') {
            $o = trim((string) $school_other);
            return $o !== '';
        }
        return isset($allowedMap[mb_strtolower($school, 'UTF-8')]);
    }
}
