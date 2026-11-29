<?php

include_once '../../config/Database.php';
include_once '../../models/Node.php';
include_once '../../helpers/Scope.php';

$data = json_decode(file_get_contents("php://input"), true); // Convert to array

if (!is_array($data) || !isset($data['type'])) {
    http_response_code(400);
    echo json_encode(['error' => 'A node type is required']);
    return;
}

try {
    $database = new Database();
    $db = $database->connect();
    $node = new Node($db);

    // Resolve the program and its period before writing. A program-scoped node
    // without a program is rejected here, not stored as an orphan.
    $scope = Scope::forWrite($db, (string) $data['type'], $data);

    $result = $node->add(
        $data['type'],
        $data['data'] ?? [],
        $data['company_id'] ?? null,
        $data['parent_id'] ?? null,
        $data['created_by'] ?? null,
        $data['submitted_by_name'] ?? null,
        $scope['columns']
    );

    echo json_encode($result);

} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode([
        'error' => $e->getMessage(),
        'code' => 'INVALID_SCOPE'
    ]);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'error' => $e->getMessage()
    ]);
}
