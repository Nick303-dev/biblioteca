<?php
require_once __DIR__ . '/conn.php';

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$pdo = $conn;

$method = $_SERVER['REQUEST_METHOD'];
$id = null;
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $tmpId = (int)$_GET['id'];
    if ($tmpId > 0) {
        $id = $tmpId;
    }
}

switch ($method) {

    // READ
    case 'GET':
        if ($id) {
            $stmt = $pdo->prepare("
                SELECT id, isbn, titolo, autore, anno_pubbl, genere, sinossi, editore, copie_totali, copie_disponibili, data_inserimento
                FROM libri WHERE id = :id
            ");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $libro = $stmt->fetch();
            if (!$libro) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => "Libro con id=$id non trovato."], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'message' => 'Libro trovato.', 'data' => $libro], JSON_PRETTY_PRINT);
            exit;
        } else {
            $where = [];
            $params = [];
            if (!empty($_GET['titolo'])) {
                $where[] = "titolo LIKE :titolo";
                $params['titolo'] = '%' . $_GET['titolo'] . '%';
            }
            if (!empty($_GET['autore'])) {
                $where[] = "autore LIKE :autore";
                $params['autore'] = '%' . $_GET['autore'] . '%';
            }
            if (!empty($_GET['genere'])) {
                $where[] = "genere LIKE :genere";
                $params['genere'] = '%' . $_GET['genere'] . '%';
            }
            if (isset($_GET['disponibile']) && $_GET['disponibile'] == '1') {
                $where[] = "copie_disponibili > 0";
            }
            $sql = "SELECT id, isbn, titolo, autore, anno_pubbl, genere, editore, copie_totali, copie_disponibili, data_inserimento FROM libri";
            if (!empty($where)) {
                $sql .= " WHERE " . implode(' AND ', $where);
            }
            $sql .= " ORDER BY titolo";
            $stmt = $pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue(":$key", $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $libri = $stmt->fetchAll();
            echo json_encode([
                'success' => true,
                'message' => 'Lista libri.',
                'data'    => ['totale' => count($libri), 'libri' => $libri]
            ], JSON_PRETTY_PRINT);
            exit;
        }
        break;

    // CREATE
    case 'POST':
        $cont  = file_get_contents('php://input');
        $body = json_decode($cont, true);
        if (!is_array($body)) {
            $body = [];
        }

        $required = ['isbn', 'titolo', 'autore', 'anno_pubbl'];
        foreach ($required as $field) {
            if (!isset($body[$field]) || $body[$field] === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => "Campo obbligatorio mancante: '$field'"], JSON_PRETTY_PRINT);
                exit;
            }
        }

        $check = $pdo->prepare("SELECT id FROM libri WHERE isbn = :isbn");
        $check->bindValue(':isbn', (string)$body['isbn'], PDO::PARAM_STR);
        $check->execute();
        if ($check->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'ISBN già presente.'], JSON_PRETTY_PRINT);
            exit;
        }

        $copie_totali = isset($body['copie_totali']) ? (int)$body['copie_totali'] : 1;
        if ($copie_totali < 1) $copie_totali = 1;

        $stmt = $pdo->prepare("
            INSERT INTO libri
                (isbn, titolo, autore, anno_pubbl, genere, sinossi, editore, copie_totali, copie_disponibili)
            VALUES (:isbn, :titolo, :autore, :anno_pubbl, :genere, :sinossi, :editore, :copie_totali, :copie_disponibili)
        ");
        $stmt->bindValue(':isbn', trim((string)$body['isbn']), PDO::PARAM_STR);
        $stmt->bindValue(':titolo', trim((string)$body['titolo']), PDO::PARAM_STR);
        $stmt->bindValue(':autore', trim((string)$body['autore']), PDO::PARAM_STR);
        $stmt->bindValue(':anno_pubbl', (int)$body['anno_pubbl'], PDO::PARAM_INT);
        $stmt->bindValue(':genere', !empty($body['genere']) ? trim((string)$body['genere']) : null, PDO::PARAM_STR);
        $stmt->bindValue(':sinossi', !empty($body['sinossi']) ? trim((string)$body['sinossi']) : null, PDO::PARAM_STR);
        $stmt->bindValue(':editore', !empty($body['editore']) ? trim((string)$body['editore']) : null, PDO::PARAM_STR);
        $stmt->bindValue(':copie_totali', $copie_totali, PDO::PARAM_INT);
        $stmt->bindValue(':copie_disponibili', $copie_totali, PDO::PARAM_INT);
        $stmt->execute();

        $nuovoId = (int)$pdo->lastInsertId();
        $sel = $pdo->prepare("
            SELECT id, isbn, titolo, autore, anno_pubbl, genere, editore, copie_totali, copie_disponibili, data_inserimento
            FROM libri WHERE id = :id
        ");
        $sel->bindValue(':id', $nuovoId, PDO::PARAM_INT);
        $sel->execute();
        $nuovo = $sel->fetch();

        http_response_code(201);
        echo json_encode(['success' => true, 'message' => 'Libro aggiunto al catalogo.', 'data' => $nuovo], JSON_PRETTY_PRINT);
        exit;
        break;

    // UPDATE
    case 'PUT':
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Specificare ?id=N per aggiornare un libro.'], JSON_PRETTY_PRINT);
            exit;
        }

        $check = $pdo->prepare("SELECT id FROM libri WHERE id = :id");
        $check->bindValue(':id', $id, PDO::PARAM_INT);
        $check->execute();
        if (!$check->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Libro con id=$id non trovato."], JSON_PRETTY_PRINT);
            exit;
        }

        $cont  = file_get_contents('php://input');
        $body = json_decode($cont, true);
        if (!is_array($body)) {
            $body = [];
        }

        $allowed = ['isbn', 'titolo', 'autore', 'anno_pubbl', 'genere', 'sinossi', 'editore', 'copie_totali'];
        $sets    = [];
        $params  = [];

        foreach ($allowed as $field) {
            if (isset($body[$field])) {
                $sets[]         = "$field = :$field";
                $params[$field] = $body[$field];
            }
        }

        if (empty($sets)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Nessun campo valido da aggiornare.'], JSON_PRETTY_PRINT);
            exit;
        }

        $sql  = "UPDATE libri SET " . implode(', ', $sets) . " WHERE id = :id";
        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $type = ($key === 'anno_pubbl' || $key === 'copie_totali') ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue(":$key", $value, $type);
        }
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        // Aggiorna copie_disponibili se copie_totali è cambiato
        if (isset($body['copie_totali'])) {
            $nuoveCopie = (int)$body['copie_totali'];
            $stmt = $pdo->prepare("
            UPDATE libri 
            SET copie_disponibili = :nuove_totali - (copie_totali - copie_disponibili)
            WHERE id = :id
            ");
            $stmt->bindValue(':nuove_totali', $nuoveCopie, PDO::PARAM_INT);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
        }

        $sel = $pdo->prepare("
            SELECT id, isbn, titolo, autore, anno_pubbl, genere, editore, copie_totali, copie_disponibili, data_inserimento
            FROM libri WHERE id = :id
        ");
        $sel->bindValue(':id', $id, PDO::PARAM_INT);
        $sel->execute();
        $aggiornato = $sel->fetch();

        echo json_encode(['success' => true, 'message' => 'Libro aggiornato.', 'data' => $aggiornato], JSON_PRETTY_PRINT);
        exit;
        break;

    // DELETE
    case 'DELETE':
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Specificare ?id=N per eliminare un libro.'], JSON_PRETTY_PRINT);
            exit;
        }

        $check = $pdo->prepare("SELECT id, copie_totali, copie_disponibili FROM libri WHERE id = :id");
        $check->bindValue(':id', $id, PDO::PARAM_INT);
        $check->execute();
        $libro = $check->fetch();
        if (!$libro) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Libro con id=$id non trovato."], JSON_PRETTY_PRINT);
            exit;
        }
        if ($libro['copie_disponibili'] < $libro['copie_totali']) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Impossibile eliminare: il libro ha copie in prestito.'], JSON_PRETTY_PRINT);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM libri WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        echo json_encode(['success' => true, 'message' => "Libro id=$id eliminato dal catalogo."], JSON_PRETTY_PRINT);
        exit;
        break;

    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Metodo HTTP non supportato.'], JSON_PRETTY_PRINT);
        exit;
}