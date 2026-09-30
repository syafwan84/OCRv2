<?php

namespace Registry;

/**
 * Version history for patient records.
 *
 * Every save to a section of a patient's record is wrapped in track(): the
 * section is snapshotted before and after the write, a new version is stored
 * when anything changed, and the audit trail gets the field-level before/after
 * values. Any earlier version can be restored, which itself becomes a new
 * version, so nothing is ever lost by restoring.
 */
final class History
{
    /**
     * Sections that keep history. 'key' marks sections holding several rows per
     * patient (one per parameter/timepoint); the others hold at most one row.
     */
    public const SECTIONS = [
        'patient'           => ['label' => 'Patient details',             'page' => 'patients'],
        'detection'         => ['label' => 'Detection & Referral',        'page' => 'detection'],
        'diagnosis'         => ['label' => 'Diagnostic Pathway',          'page' => 'diagnosis'],
        'staging'           => ['label' => 'Staging & MDT',               'page' => 'staging'],
        'treatment_plan'    => ['label' => 'Treatment Planning',          'page' => 'treatment'],
        'surgery'           => ['label' => 'Surgery',                     'page' => 'surgery'],
        'adjuvant'          => ['label' => 'Adjuvant Therapy',            'page' => 'adjuvant'],
        'rehab_assessments' => ['label' => 'Rehabilitation assessments',  'page' => 'rehab', 'key' => 'parameter'],
        'anthropometry'     => ['label' => 'Anthropometry',               'page' => 'rehab', 'key' => 'timepoint'],
        'followups'         => ['label' => 'Follow-up visits',            'page' => 'survivorship', 'key' => 'timepoint'],
        'outcomes'          => ['label' => 'Outcomes & Research',         'page' => 'outcomes'],
    ];

    /** Columns that describe the row itself rather than clinical content. */
    private const META = ['id', 'patient_id', 'created_at', 'updated_at', 'deleted_at', 'deleted_by'];

    public static function label(string $section): string
    {
        return self::SECTIONS[$section]['label'] ?? $section;
    }

    /** Sections kept for the given page, e.g. 'rehab' → rehab_assessments, anthropometry. */
    public static function sectionsForPage(string $page): array
    {
        $out = [];
        foreach (self::SECTIONS as $section => $meta) {
            if ($meta['page'] === $page) {
                $out[] = $section;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ snapshots

    /** Current state of one section for one patient; null when nothing is recorded. */
    public static function snapshot(string $section, int $patientId): ?array
    {
        self::assertSection($section);

        if ($section === 'patient') {
            $row = Database::one('SELECT * FROM patients WHERE id = ?', [$patientId]);
            if ($row === null) {
                return null;
            }
            $factors = array_column(
                Database::all('SELECT factor FROM patient_risk_factors WHERE patient_id = ? ORDER BY factor', [$patientId]),
                'factor'
            );

            return self::strip($row) + ['risk_factors' => $factors];
        }

        $key = self::SECTIONS[$section]['key'] ?? null;

        if ($key === null) {
            $row = Database::one("SELECT * FROM {$section} WHERE patient_id = ?", [$patientId]);

            return $row === null ? null : self::strip($row);
        }

        $rows = Database::all("SELECT * FROM {$section} WHERE patient_id = ? ORDER BY {$key}", [$patientId]);
        if ($rows === []) {
            return null;
        }

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row[$key]] = self::strip($row);
        }

        return $out;
    }

    private static function strip(array $row): array
    {
        return array_diff_key($row, array_flip(self::META));
    }

    // -------------------------------------------------------------- tracking

    /**
     * Run $write as a tracked change to one section of a patient's record.
     *
     * @param array{note?: string, action?: string, details?: string} $options
     */
    public static function track(string $section, int $patientId, callable $write, array $options = []): mixed
    {
        self::assertSection($section);

        return Database::transaction(static function () use ($section, $patientId, $write, $options) {
            $before = self::snapshot($section, $patientId);
            $result = $write();
            $after  = self::snapshot($section, $patientId);

            $changes = self::diff($before, $after);
            if ($changes === []) {
                return $result;
            }

            // Records that existed before history was kept get their original
            // state stored first, so the very first edit is still reversible.
            if ($before !== null && !self::hasVersions($section, $patientId)) {
                self::storeVersion($section, $patientId, $before, 'State before version history was kept');
            }

            $version = self::storeVersion($section, $patientId, $after, $options['note'] ?? null);

            $details = trim(($options['details'] ?? self::label($section)) . " · version {$version}");
            Audit::record($options['action'] ?? 'update', $section, $patientId, $details, $changes);

            return $result;
        });
    }

    /** Store the first version of a newly created record (no "before" to compare). */
    public static function recordCreated(string $section, int $patientId, string $note): void
    {
        $after = self::snapshot($section, $patientId);
        if ($after !== null) {
            self::storeVersion($section, $patientId, $after, $note);
        }
    }

    private static function hasVersions(string $section, int $patientId): bool
    {
        return Database::value(
            'SELECT COUNT(*) FROM record_versions WHERE patient_id = ? AND section = ?',
            [$patientId, $section]
        ) > 0;
    }

    private static function storeVersion(string $section, int $patientId, ?array $data, ?string $note): int
    {
        $version = 1 + (int) Database::value(
            'SELECT MAX(version) FROM record_versions WHERE patient_id = ? AND section = ?',
            [$patientId, $section]
        );

        $user = Auth::user();

        Database::insert('record_versions', [
            'patient_id' => $patientId,
            'section'    => $section,
            'version'    => $version,
            'data'       => $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE),
            'note'       => $note,
            'user_id'    => $user['id'] ?? null,
            'username'   => $user['username'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $version;
    }

    // ----------------------------------------------------------------- diffs

    /**
     * Field-level differences between two snapshots.
     *
     * @return array<int, array{field: string, from: mixed, to: mixed}>
     */
    public static function diff(?array $before, ?array $after): array
    {
        $a = self::flatten($before ?? []);
        $b = self::flatten($after ?? []);

        $changes = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $field) {
            $from = $a[$field] ?? null;
            $to   = $b[$field] ?? null;
            if (self::normalise($from) !== self::normalise($to)) {
                $changes[] = ['field' => $field, 'from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }

    /** Turn a snapshot into "Field" / "Row › Field" => scalar pairs. */
    private static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $label = $prefix . self::humanise((string) $key);
            if (is_array($value) && !array_is_list($value)) {
                $out += self::flatten($value, $label . ' › ');
            } elseif (is_array($value)) {
                $out[$label] = $value === [] ? null : implode(', ', $value);
            } else {
                $out[$label] = $value;
            }
        }

        return $out;
    }

    private static function normalise(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (is_float($value) || (is_string($value) && is_numeric($value))) {
            return (string) (0 + $value);
        }

        return (string) $value;
    }

    private static function humanise(string $key): string
    {
        $words = str_replace('_', ' ', $key);
        $words = preg_replace(['/\bmdt\b/i', '/\bdoi\b/i', '/\bmm\b/', '/\bcm\b/', '/\brt\b/i', '/\bic\b/i', '/\bpni\b/i', '/\blvi\b/i', '/\bene\b/i', '/\bbmi\b/i'],
                              ['MDT', 'DOI', 'mm', 'cm', 'RT', 'IC', 'PNI', 'LVI', 'ENE', 'BMI'], $words);

        return ucfirst($words);
    }

    // ------------------------------------------------------------- reading

    /** @return array<int, array<string, mixed>> newest first, each with 'changes' vs the version before it */
    public static function versions(int $patientId, ?string $section = null): array
    {
        $sql    = 'SELECT * FROM record_versions WHERE patient_id = ?';
        $params = [$patientId];
        if ($section !== null) {
            $sql     .= ' AND section = ?';
            $params[] = $section;
        }
        $rows = Database::all($sql . ' ORDER BY section, version', $params);

        $previous = [];
        foreach ($rows as &$row) {
            $data           = $row['data'] === null ? null : json_decode($row['data'], true);
            $row['changes'] = array_key_exists($row['section'], $previous)
                ? self::diff($previous[$row['section']], $data)
                : self::diff(null, $data);
            $row['first']   = !array_key_exists($row['section'], $previous);
            $previous[$row['section']] = $data;
        }
        unset($row);

        usort($rows, static fn ($a, $b) => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);

        // The newest version of each section is what is on record now.
        $seen = [];
        foreach ($rows as &$row) {
            $row['current'] = !isset($seen[$row['section']]);
            $seen[$row['section']] = true;
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, int> section => number of versions */
    public static function counts(int $patientId): array
    {
        $out = [];
        foreach (Database::all('SELECT section, COUNT(*) AS n FROM record_versions WHERE patient_id = ? GROUP BY section', [$patientId]) as $row) {
            $out[$row['section']] = (int) $row['n'];
        }

        return $out;
    }

    // ------------------------------------------------------------- restoring

    /**
     * Put a section back to the state saved in one version. Returns the
     * version row that was restored.
     */
    public static function restore(int $versionId): array
    {
        $version = Database::one('SELECT * FROM record_versions WHERE id = ?', [$versionId]);
        if ($version === null) {
            throw new \RuntimeException('That version could not be found.');
        }

        $section   = $version['section'];
        $patientId = (int) $version['patient_id'];
        $data      = $version['data'] === null ? null : json_decode($version['data'], true);

        self::track($section, $patientId, static function () use ($section, $patientId, $data): void {
            self::apply($section, $patientId, $data);
        }, [
            'note'    => "Restored from version {$version['version']}",
            'action'  => 'restore',
            'details' => self::label($section) . " restored from version {$version['version']}",
        ]);

        return $version;
    }

    private static function apply(string $section, int $patientId, ?array $data): void
    {
        if ($section === 'patient') {
            if ($data === null) {
                return;
            }
            $factors = $data['risk_factors'] ?? [];
            $row     = self::onlyColumns('patients', array_diff_key($data, ['risk_factors' => true]));
            Database::update('patients', $row + ['updated_at' => date('Y-m-d H:i:s')], 'id', $patientId);

            Database::run('DELETE FROM patient_risk_factors WHERE patient_id = ?', [$patientId]);
            foreach ((array) $factors as $factor) {
                Database::insert('patient_risk_factors', ['patient_id' => $patientId, 'factor' => (string) $factor]);
            }

            return;
        }

        $key = self::SECTIONS[$section]['key'] ?? null;

        if ($key === null) {
            if ($data === null) {
                Database::run("DELETE FROM {$section} WHERE patient_id = ?", [$patientId]);
            } else {
                Database::upsertPhase($section, $patientId, self::onlyColumns($section, $data));
            }

            return;
        }

        Database::run("DELETE FROM {$section} WHERE patient_id = ?", [$patientId]);
        foreach ($data ?? [] as $row) {
            Database::insert($section, self::onlyColumns($section, $row) + ['patient_id' => $patientId]);
        }
    }

    /** Keep only keys that are real columns, so a snapshot can never reach others. */
    private static function onlyColumns(string $table, array $data): array
    {
        $allowed = array_diff(Database::columns($table), self::META);

        return array_intersect_key($data, array_flip($allowed));
    }

    private static function assertSection(string $section): void
    {
        if (!isset(self::SECTIONS[$section])) {
            throw new \InvalidArgumentException("Unknown history section: {$section}");
        }
    }
}
