<?php
declare(strict_types=1);

/**
 * The `industries` taxonomy: a self-referencing hierarchy via parent_id.
 *
 * Read-only. The taxonomy is maintained in Admin -> Industries and is used for
 * reporting, so the profile borrows it rather than introducing a second sector
 * list (Discovery decision D6).
 */
final class IndustryRepository
{
    /** Hard cap on the ancestor walk, so a cyclic parent_id cannot hang a request. */
    public const MAX_DEPTH = 6;

    public function __construct(private PDO $conn) {}

    /**
     * Resolves an industry and its full ancestor path.
     *
     * @return array{id:int, name:string, path:string, isActive:bool}|null
     */
    public function pathFor(int $industryId): ?array
    {
        if ($industryId <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare("SELECT id, name, parent_id, is_active FROM industries WHERE id = ?");
        $stmt->execute([$industryId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        // Walk up the ancestors, root first. The depth guard makes a cyclic
        // parent_id harmless: the walk simply stops.
        $names = [(string)$row['name']];
        $parentId = $row['parent_id'] !== null ? (int)$row['parent_id'] : null;
        $seen = [(int)$row['id'] => true];
        $depth = 0;

        while ($parentId !== null && $parentId > 0 && $depth < self::MAX_DEPTH) {
            if (isset($seen[$parentId])) {
                break; // cycle
            }
            $seen[$parentId] = true;

            $parentStmt = $this->conn->prepare("SELECT id, name, parent_id FROM industries WHERE id = ?");
            $parentStmt->execute([$parentId]);
            $parent = $parentStmt->fetch(PDO::FETCH_ASSOC);
            if (!$parent) {
                break;
            }
            array_unshift($names, (string)$parent['name']);
            $parentId = $parent['parent_id'] !== null ? (int)$parent['parent_id'] : null;
            $depth++;
        }

        return [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'path' => implode(' > ', $names),
            'isActive' => (bool)$row['is_active'],
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listActive(): array
    {
        $stmt = $this->conn->prepare("SELECT id, name, parent_id, is_active FROM industries WHERE is_active = 1 ORDER BY display_order, name");
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static function (array $r): array {
            return [
                'id' => (int)$r['id'],
                'name' => (string)$r['name'],
                'parentId' => $r['parent_id'] !== null ? (int)$r['parent_id'] : null,
                'isActive' => (bool)$r['is_active'],
            ];
        }, $rows);
    }
}
