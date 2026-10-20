<?php
declare(strict_types=1);

/**
 * The immutable profile-revision log.
 *
 * One row per ACCEPTED profile change: a snapshot of the profile state after
 * the change, plus the names of the fields that actually changed. A no-op
 * update writes nothing.
 *
 * `revision_no` is monotonic per company and is protected by
 * UNIQUE (company_id, revision_no).
 */
final class ProfileRevisionRepository
{
    public const SOURCE_PROFILE_EDIT      = 'profile_edit';
    public const SOURCE_SUBMISSION_APPLY  = 'submission_apply';
    public const SOURCE_MIGRATION         = 'migration';

    public function __construct(private PDO $conn) {}

    /**
     * The next revision number for a company.
     *
     * Runs inside the caller's transaction. The last row is locked so two
     * concurrent writers cannot both take the same number; if they do, the
     * UNIQUE constraint rejects the second and its transaction rolls back
     * rather than writing a duplicate.
     */
    public function nextRevisionNo(int $companyId): int
    {
        $stmt = $this->conn->prepare(
            "SELECT revision_no FROM company_profile_revisions
              WHERE company_id = ? AND tenant_id = ?
              ORDER BY revision_no DESC LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([$companyId, 1]);
        $last = $stmt->fetchColumn();

        return $last === false ? 1 : ((int)$last) + 1;
    }

    /**
     * @param array<string,mixed> $snapshot
     * @param array<int,string> $changedFields
     */
    public function record(
        int $companyId,
        int $revisionNo,
        array $snapshot,
        array $changedFields,
        string $source,
        ?int $actorId
    ): int {
        $stmt = $this->conn->prepare("
            INSERT INTO company_profile_revisions (
                tenant_id, company_id, revision_no, snapshot_json, changed_fields_json,
                source, changed_by, created_at
            ) VALUES (1, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $companyId,
            $revisionNo,
            json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            json_encode(array_values($changedFields), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $source,
            $actorId,
        ]);
        return (int)$this->conn->lastInsertId();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listByCompany(int $companyId, int $limit = 20): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->conn->prepare(
            "SELECT id, company_id, revision_no, snapshot_json, changed_fields_json, source, changed_by, created_at
               FROM company_profile_revisions
              WHERE company_id = ? AND tenant_id = ?
              ORDER BY revision_no DESC
              LIMIT {$limit}"
        );
        $stmt->execute([$companyId, 1]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static function (array $r): array {
            return [
                'id' => (int)$r['id'],
                'companyId' => (int)$r['company_id'],
                'revisionNo' => (int)$r['revision_no'],
                'snapshot' => $r['snapshot_json'] !== null ? json_decode((string)$r['snapshot_json'], true) : null,
                'changedFields' => $r['changed_fields_json'] !== null ? json_decode((string)$r['changed_fields_json'], true) : [],
                'source' => (string)$r['source'],
                'changedBy' => $r['changed_by'] !== null ? (int)$r['changed_by'] : null,
                'createdAt' => (string)$r['created_at'],
            ];
        }, $rows);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function latest(int $companyId): ?array
    {
        $rows = $this->listByCompany($companyId, 1);
        return $rows[0] ?? null;
    }
}
