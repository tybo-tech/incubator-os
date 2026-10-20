<?php
declare(strict_types=1);

/**
 * The company-scoped product/service catalogue.
 *
 * Every read filters by company_id AND tenant_id. Offerings are deactivated
 * (is_active = 0), never hard-deleted, so revisions, reports and future
 * submissions never point at a vanished row.
 */
final class CompanyProductRepository
{
    public function __construct(private PDO $conn) {}

    /**
     * @return array<int,array<string,mixed>> raw rows
     */
    public function listByCompany(int $companyId, bool $includeInactive = true): array
    {
        $sql = "SELECT * FROM company_products_services WHERE company_id = ? AND tenant_id = ?";
        if (!$includeInactive) {
            $sql .= " AND is_active = 1";
        }
        $sql .= " ORDER BY sort_order, id";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$companyId, 1]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getById(int $id, int $companyId): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM company_products_services WHERE id = ? AND company_id = ? AND tenant_id = ?"
        );
        $stmt->execute([$id, $companyId, 1]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(int $companyId, array $data, ?int $actorId): int
    {
        $stmt = $this->conn->prepare("
            INSERT INTO company_products_services (
                tenant_id, company_id, kind, name, description, unit_price, price_basis,
                price_notes, currency, target_segment, is_active, sort_order,
                created_by, updated_by
            ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $companyId,
            (string)$data['kind'],
            (string)$data['name'],
            $data['description'] ?? null,
            $data['unit_price'] ?? null,
            (string)($data['price_basis'] ?? 'unit'),
            $data['price_notes'] ?? null,
            (string)($data['currency'] ?? 'ZAR'),
            $data['target_segment'] ?? null,
            (int)($data['is_active'] ?? 1),
            (int)($data['sort_order'] ?? 0),
            $actorId,
            $actorId,
        ]);
        return (int)$this->conn->lastInsertId();
    }

    /**
     * @param array<string,mixed> $data
     */
    public function update(int $id, int $companyId, array $data, ?int $actorId): bool
    {
        $allowed = [
            'kind', 'name', 'description', 'unit_price', 'price_basis',
            'price_notes', 'currency', 'target_segment', 'is_active', 'sort_order',
        ];
        $sets = [];
        $params = [];
        foreach ($allowed as $column) {
            if (array_key_exists($column, $data)) {
                $sets[] = "`{$column}` = ?";
                $params[] = $data[$column];
            }
        }
        if (!$sets) {
            return false;
        }
        // Parameter order follows the SQL: the SET values, then updated_by,
        // then the WHERE keys.
        $params[] = $actorId;
        $params[] = $id;
        $params[] = $companyId;
        $params[] = 1;

        $stmt = $this->conn->prepare(
            "UPDATE company_products_services SET " . implode(', ', $sets) . ", updated_by = ?
             WHERE id = ? AND company_id = ? AND tenant_id = ?"
        );
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    /**
     * Soft delete. The row stays readable for revisions and reports.
     */
    public function deactivate(int $id, int $companyId, ?int $actorId): bool
    {
        $stmt = $this->conn->prepare("
            UPDATE company_products_services
               SET is_active = 0, updated_by = ?
             WHERE id = ? AND company_id = ? AND tenant_id = ?
        ");
        $stmt->execute([$actorId, $id, $companyId, 1]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Reorders the company's offerings. Only ids that belong to the company are
     * accepted, and the submitted order defines sort_order 0..n-1.
     *
     * @param array<int,int> $orderedIds
     * @return int number of rows moved
     */
    public function reorder(int $companyId, array $orderedIds, ?int $actorId): int
    {
        if (!$orderedIds) {
            return 0;
        }
        $owned = array_map('intval', array_column($this->listByCompany($companyId), 'id'));
        $ownedLookup = array_flip($owned);

        $stmt = $this->conn->prepare("
            UPDATE company_products_services
               SET sort_order = ?, updated_by = ?
             WHERE id = ? AND company_id = ? AND tenant_id = ?
        ");

        $moved = 0;
        $order = 0;
        foreach ($orderedIds as $id) {
            $id = (int)$id;
            if (!isset($ownedLookup[$id])) {
                continue; // not ours - never touch another company's row
            }
            $stmt->execute([$order, $actorId, $id, $companyId, 1]);
            // rowCount counts CHANGED rows, so an offering already at this
            // position reports 0. Count the ids we actually wrote instead.
            $moved++;
            $order++;
        }
        return $moved;
    }

    public function countActive(int $companyId): int
    {
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) FROM company_products_services WHERE company_id = ? AND tenant_id = ? AND is_active = 1"
        );
        $stmt->execute([$companyId, 1]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Active offerings with no captured price. An offering is priced when
     * unit_price is set, or when the basis is 'custom' and price_notes is set.
     */
    public function countUnpricedActive(int $companyId): int
    {
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) FROM company_products_services
             WHERE company_id = ? AND tenant_id = ? AND is_active = 1
               AND unit_price IS NULL
               AND NOT (price_basis = 'custom' AND price_notes IS NOT NULL AND TRIM(price_notes) <> '')
        ");
        $stmt->execute([$companyId, 1]);
        return (int)$stmt->fetchColumn();
    }

    public function nextSortOrder(int $companyId): int
    {
        $stmt = $this->conn->prepare(
            "SELECT COALESCE(MAX(sort_order), -1) + 1 FROM company_products_services WHERE company_id = ? AND tenant_id = ?"
        );
        $stmt->execute([$companyId, 1]);
        return (int)$stmt->fetchColumn();
    }
}
