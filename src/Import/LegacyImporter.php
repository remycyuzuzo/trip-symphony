<?php

declare(strict_types=1);

namespace App\Import;

use App\Content\RichTextSanitizer;
use App\Entity\ArticleStatus;
use Doctrine\DBAL\Connection;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class LegacyImporter
{
    private const array TABLES = [
        'admin_user' => ['users', 'usr_id', 'usr_full_name AS full_name'],
        'article' => ['articles', 'article_id', 'title, description, body, thumbnail, date AS created_at, article_type AS type, status, user_id AS author_id'],
        'project' => ['dvt_projects', 'proj_id', 'proj_title AS title, proj_subtitle AS subtitle, project_essay AS body, proj_thumbnail AS thumbnail, date_started AS started_at, status AS legacy_status'],
        'board_member' => ['boards', 'id', 'fname AS first_name, lname AS last_name, position, status'],
        'staff_position' => ['employee_positions', 'pos_id', 'pos_title AS title, emp_max_number AS max_headcount'],
        'staff_member' => ['employees', 'emp_id', 'emp_first_name AS first_name, emp_sec_name AS last_name, emp_bio AS bio, emp_pic AS photo, emp_status AS status, emp_pos_id AS position_id'],
        'staff_phone' => ['employee_phone', 'id', 'phone_number AS number, emp_id AS staff_member_id'],
        'staff_email' => ['emp_email_addr', 'id', 'email_addr AS address, emp_id AS staff_member_id'],
        'contact_message' => ['messages', 'msg_id', 'sender_name, sender_email, subject, message AS body, sender_country AS country, date_sent AS received_at'],
    ];

    private readonly AsciiSlugger $slugger;

    public function __construct(
        private readonly Connection $target,
        private readonly RichTextSanitizer $sanitizer,
    ) {
        $this->slugger = new AsciiSlugger('en');
    }

    /**
     * @return array<string, array{ready: int, existing: int}>
     */
    public function run(Connection $source, bool $apply, bool $includeStaffContacts, bool $includeMessages): array
    {
        if ($source->getDatabase() === $this->target->getDatabase()
            && $source->fetchOne('SELECT @@server_uuid') === $this->target->fetchOne('SELECT @@server_uuid')
        ) {
            throw new LegacyImportException('Choose distinct source and target databases.');
        }

        $source->executeStatement("SET SESSION time_zone = '+00:00'");
        $this->validateRelations($source, $includeStaffContacts);

        $import = function () use ($source, $apply, $includeStaffContacts, $includeMessages): array {
            $summary = [];
            $projectSlugs = array_fill_keys($this->target->fetchFirstColumn('SELECT slug FROM project'), true);

            foreach (self::TABLES as $target => [$table, $idColumn, $columns]) {
                if ((!$includeStaffContacts && \in_array($target, ['staff_phone', 'staff_email'], true))
                    || (!$includeMessages && 'contact_message' === $target)) {
                    continue;
                }

                $summary[$target] = ['ready' => 0, 'existing' => 0];

                // These identifiers are fixed mappings, never supplied by the source records.
                foreach ($source->iterateAssociative("SELECT $idColumn AS id, $columns FROM $table ORDER BY $idColumn") as $row) {
                    $id = (int) $row['id'];

                    if ($id < 1) {
                        throw new LegacyImportException("Invalid source record ID in $table.");
                    }

                    $existing = $this->target->fetchAssociative("SELECT legacy_id FROM $target WHERE id = ?", [$id]);

                    if (false !== $existing) {
                        if ((int) $existing['legacy_id'] !== $id) {
                            throw new LegacyImportException("Record $id in $target conflicts with an existing record.");
                        }

                        ++$summary[$target]['existing'];
                        continue;
                    }

                    $row['legacy_id'] = $id;
                    $row = $this->mapRow($target, $row);

                    if ('project' === $target) {
                        $slug = $this->slugger->slug((string) $row['title'])->lower()->toString();
                        $slug = '' === $slug ? 'project' : $slug;
                        if (isset($projectSlugs[$slug])) {
                            $slug .= '-'.$id;
                        }
                        if (isset($projectSlugs[$slug])) {
                            throw new LegacyImportException("Project $id has a conflicting slug.");
                        }
                        $projectSlugs[$slug] = true;
                        $row['slug'] = $slug;
                    }

                    if ($apply) {
                        $this->target->insert($target, $row);
                    }
                    ++$summary[$target]['ready'];
                }
            }

            return $summary;
        };

        return $apply ? $this->target->transactional($import) : $import();
    }

    private function validateRelations(Connection $source, bool $includeStaffContacts): void
    {
        $checks = [
            'articles' => 'articles a LEFT JOIN users u ON u.usr_id = a.user_id WHERE u.usr_id IS NULL',
            'employees' => "employees e LEFT JOIN employee_positions p ON e.emp_pos_id REGEXP '^[0-9]+$' AND p.pos_id = CAST(e.emp_pos_id AS UNSIGNED) WHERE p.pos_id IS NULL",
        ];

        if ($includeStaffContacts) {
            $checks['employee_phone'] = 'employee_phone c LEFT JOIN employees e ON e.emp_id = c.emp_id WHERE e.emp_id IS NULL';
            $checks['emp_email_addr'] = 'emp_email_addr c LEFT JOIN employees e ON e.emp_id = c.emp_id WHERE e.emp_id IS NULL';
        }

        foreach ($checks as $label => $query) {
            $count = (int) $source->fetchOne('SELECT COUNT(*) FROM '.$query);
            if ($count > 0) {
                throw new LegacyImportException("$label has $count records with missing references.");
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function mapRow(string $table, array $row): array
    {
        switch ($table) {
            case 'admin_user':
                $row['active'] = 0;
                break;
            case 'article':
                $row['body'] = $this->sanitizer->sanitize((string) $row['body']);
                $row['thumbnail'] = $this->imageFilename((string) $row['thumbnail']);
                $row['status'] = 'published' === $row['status'] ? ArticleStatus::Published->value : ArticleStatus::Draft->value;
                break;
            case 'project':
                $row['body'] = $this->sanitizer->sanitize((string) $row['body']);
                $row['thumbnail'] = $this->imageFilename((string) $row['thumbnail']);
                $row['published'] = 0;
                if ('0000-00-00 00:00:00' === $row['started_at']) {
                    $row['started_at'] = null;
                }
                break;
            case 'staff_member':
                $row['photo'] = $this->imageFilename((string) $row['photo']);
                $row['position_id'] = (int) $row['position_id'];
                break;
        }

        return $row;
    }

    private function imageFilename(string $candidate): ?string
    {
        if (str_contains($candidate, '/') || str_contains($candidate, '\\')
            || preg_match('/[\x00-\x1f]|:/', $candidate)
            || !\in_array(strtolower(pathinfo($candidate, \PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
        ) {
            return null;
        }

        return $candidate;
    }
}
