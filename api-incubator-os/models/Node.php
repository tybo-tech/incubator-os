<?php

require_once 'MetaValueSyncService.php';

class Node
{
    private $conn;
    private $metaSync;

    public function __construct($db)
    {
        $this->conn = $db;
        $this->metaSync = new MetaValueSyncService($db);
    }

    public function getConnection()
    {
        return $this->conn;
    }

    public function updateCompanyId(int $id, int $companyId): void
    {
        $stmt = $this->conn->prepare("UPDATE nodes SET company_id = ? WHERE id = ?");
        $stmt->execute([$companyId, $id]);
    }

    public function clearCompanyId(int $companyId): void
    {
        $stmt = $this->conn->prepare("UPDATE nodes SET company_id = NULL WHERE company_id = ?");
        $stmt->execute([$companyId]);
    }

    public function patchNodeData(int $id, array $patch): void
    {
        $node = $this->getById($id);
        if (!$node) return;
        $data = json_decode(json_encode($node['data']), true) ?? [];
        foreach ($patch as $key => $value) {
            $data[$key] = $value;
        }
        $this->update($id, $data);
    }

    public function add($type, $data, $companyId = null, $parentId = null, $createdBy = null, $submittedByName = null, array $scope = [])
    {
        $columns = ['type', 'company_id', 'data', 'parent_id', 'created_by', 'updated_by', 'submitted_by_name'];
        $values = [$type, $companyId, json_encode($data), $parentId, $createdBy, $createdBy, $submittedByName];

        // Program scope columns are only written when resolved, so node types
        // outside a program keep working before and after migration 30.
        foreach (['program_id', 'fiscal_calendar_id', 'financial_year_id', 'quarter', 'period_date'] as $column) {
            if (array_key_exists($column, $scope)) {
                $columns[] = $column;
                $values[] = $scope[$column];
            }
        }

        $query = 'INSERT INTO nodes (' . implode(', ', $columns) . ') VALUES ('
            . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $stmt = $this->conn->prepare($query);
        $stmt->execute($values);

        $id = $this->conn->lastInsertId();

        // Sync flat meta fields
        // $this->metaSync->sync($id, $type, $companyId, $data);

        return $this->getById($id);
    }

    public function update($id, $data, $updatedBy = null)
    {
        $query = "UPDATE nodes SET data = ?, updated_by = ?, updated_at = NOW() WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            json_encode($data),
            $updatedBy,
            $id
        ]);

        // Fetch updated node for metadata sync
        $node = $this->getById($id);

        // Sync updated meta values
        // $this->metaSync->sync($id, $node['type'], $node['company_id'], $data);

        return $node;
    }

    public function getById($id)
    {
        $stmt = $this->conn->prepare("SELECT * FROM nodes WHERE id = ?");
        $stmt->execute([$id]);

        if ($stmt->rowCount()) {
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            $item['data'] = json_decode($item['data']);
            return $item;
        }

        return null;
    }

    public function getByType($type)
    {
        $stmt = $this->conn->prepare("SELECT * FROM nodes WHERE type = ?");
        $stmt->execute([$type]);

        $results = [];
        while ($item = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $item['data'] = json_decode($item['data']);
            $results[] = $item;
        }

        return $results;
    }

    // get by company_id
    public function getByCompanyId($companyId, $type = null)
    {
        if ($type) {
            $stmt = $this->conn->prepare("SELECT * FROM nodes WHERE company_id = ? AND type = ?");
            $stmt->execute([$companyId, $type]);
        } else {
            $stmt = $this->conn->prepare("SELECT * FROM nodes WHERE company_id = ?");
            $stmt->execute([$companyId]);
        }

        if ($stmt->rowCount() === 0) {
            return [];
        }

        $results = [];
        while ($item = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $item['data'] = json_decode($item['data']);
            $results[] = $item;
        }

        return $results;
    }

    public function search($type = null, $parentId = null, $companyId = null, $submittedByName = null, $createdBy = null)
    {
        $query = "SELECT * FROM nodes WHERE 1=1";
        $params = [];

        if ($type !== null) {
            $query .= " AND type = ?";
            $params[] = $type;
        }

        if ($parentId !== null) {
            $query .= " AND parent_id = ?";
            $params[] = $parentId;
        }

        if ($companyId !== null) {
            $query .= " AND company_id = ?";
            $params[] = $companyId;
        }

        if ($submittedByName !== null) {
            $query .= " AND submitted_by_name = ?";
            $params[] = $submittedByName;
        }

        if ($createdBy !== null) {
            $query .= " AND created_by = ?";
            $params[] = $createdBy;
        }

        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);

        $results = [];
        while ($item = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $item['data'] = json_decode($item['data']);
            $results[] = $item;
        }

        return $results;
    }

    public function delete($id)
    {
        // Remove from meta_values as well
        // $this->metaSync->deleteByNodeId($id);

        $stmt = $this->conn->prepare("DELETE FROM nodes WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public function getBySubmittedByName($submittedByName, $type = null, $parentId = null)
    {
        $query = "SELECT * FROM nodes WHERE submitted_by_name = ?";
        $params = [$submittedByName];

        if ($type !== null) {
            $query .= " AND type = ?";
            $params[] = $type;
        }

        if ($parentId !== null) {
            $query .= " AND parent_id = ?";
            $params[] = $parentId;
        }

        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);

        $results = [];
        while ($item = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $item['data'] = json_decode($item['data']);
            $results[] = $item;
        }

        return $results;
    }

    public function addRange($items)
    {
        $this->conn->beginTransaction();
        try {
            $results = [];
            foreach ($items as $item) {
                $results[] = $this->add($item->type, $item->data, $item->company_id ?? null, $item->parent_id ?? null, $item->created_by ?? null, $item->submitted_by_name ?? null);
            }
            $this->conn->commit();
            return $results;
        } catch (Exception $e) {
            $this->conn->rollBack();
            return ['ERROR', $e->getMessage()];
        }
    }

    public function updateRange($items)
    {
        $this->conn->beginTransaction();
        try {
            $results = [];
            foreach ($items as $item) {
                $results[] = $this->update($item->id, $item->data, $item->updated_by ?? null);
            }
            $this->conn->commit();
            return $results;
        } catch (Exception $e) {
            $this->conn->rollBack();
            return ['ERROR', $e->getMessage()];
        }
    }
}
