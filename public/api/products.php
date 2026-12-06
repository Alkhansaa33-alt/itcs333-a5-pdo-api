<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/db.php';
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}
//

function readProduct(): array
{
    $body = json_decode(file_get_contents('php://input'));

    if (!is_object($body)) {
        respond(422, [
            'error' => 'validation',
            'fields' => ['body' => 'Expected a JSON object.']
        ]);
    }

    $name = is_string($body->name ?? null) ? trim($body->name) : '';
    $price = $body->price ?? null;
    $stock = property_exists($body, 'stock') ? $body->stock : 0;
    $fields = [];

    if (!preg_match('/\A.{1,100}\z/us', $name)) {
        $fields['name'] = 'Enter a name between 1 and 100 characters.';
    }

    if ((!is_int($price) && !is_float($price)) || !is_finite($price) || $price < 0) {
        $fields['price'] = 'Enter a number greater than or equal to zero.';
    }

    if (!is_int($stock) || $stock < 0) {
        $fields['stock'] = 'Enter a whole number greater than or equal to zero.';
    }

    if ($fields) {
        respond(422, ['error' => 'validation', 'fields' => $fields]);
    }

    return ['name' => $name, 'price' => $price, 'stock' => $stock];
}

function findProduct(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if ($row === false) {
        respond(404, ['error' => 'not found']);
    }

    return $row;
}

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, DELETE');
    respond(405, ['error' => 'method not allowed']);
}

$pdo = db();

// GET: list all products
if ($method === 'GET' && !array_key_exists('id', $_GET)) {
    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products ORDER BY id');
    $stmt->execute();
    respond(200, $stmt->fetchAll());
}

// POST: create a product
if ($method === 'POST') {
    $product = readProduct();
    $stmt = $pdo->prepare(
        'INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)'
    );
    $stmt->execute($product);
    respond(201, findProduct($pdo, (int) $pdo->lastInsertId()));
}

// The remaining operations require a product ID.
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);

if ($id === false) {
    respond(404, ['error' => 'not found']);
}

// GET: return one product
if ($method === 'GET') {
    respond(200, findProduct($pdo, $id));
}

// DELETE: remove one product
if ($method === 'DELETE') {
    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        respond(404, ['error' => 'not found']);
    }

    respond(200, ['deleted' => true]);
}
// PUT: update the product and return its saved values
$product = readProduct();
$product['id'] = $id;

$stmt = $pdo->prepare(
    'UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id'
);
$stmt->execute($product);
respond(200, findProduct($pdo, $id));
// 