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
            $stmt = $pdo->prepare("SELECT * FROM libri WHERE id = :id");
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
            $where  = [];
            $params = [];

            if (!empty($_GET['titolo'])) {
                $where[]          = "titolo LIKE :titolo";
                $params['titolo'] = '%' . $_GET['titolo'] . '%';
            }
            if (!empty($_GET['autore'])) {
                $where[]          = "autore LIKE :autore";
                $params['autore'] = '%' . $_GET['autore'] . '%';
            }
            if (!empty($_GET['genere'])) {
                $where[]          = "genere LIKE :genere";
                $params['genere'] = '%' . $_GET['genere'] . '%';
            }
            if (isset($_GET['disponibile']) && $_GET['disponibile'] === '1') {
                $where[] = "copie_disponibili > 0";
            }

            $sql = "SELECT id, isbn, titolo, autore, anno_pubbl, genere,
                           editore, copie_totali, copie_disponibili
                    FROM libri";
            if ($where) {
                $sql .= " WHERE " . implode(' AND ', $where);
            }
            $sql .= " ORDER BY titolo ASC";

            $stmt = $pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue(":$key", $value, PDO::PARAM_STR);
            }
            $stmt->execute();
            $libri = $stmt->fetchAll();

            echo json_encode([
                'success' => true,
                'message' => 'Lista libri recuperata.',
                'data'    => [
                    'totale' => count($libri),
                    'libri'  => $libri
                ]
            ], JSON_PRETTY_PRINT);
            exit;
        }
        break;

    // CREATE
    case 'POST':
        $cont = file_get_contents('php://input');
        $body = json_decode($cont, true);
        if (!is_array($body)) {
            $body = [];
        }

        $required = ['isbn', 'titolo', 'autore', 'anno_pubbl'];
        foreach ($required as $campo) {
            if (!isset($body[$campo]) || $body[$campo] === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => "Campo obbligatorio mancante: '$campo'"], JSON_PRETTY_PRINT);
                exit;
            }
        }

        $check = $pdo->prepare("SELECT id FROM libri WHERE isbn = :isbn");
        $check->bindValue(':isbn', $body['isbn'], PDO::PARAM_STR);
        $check->execute();
        if ($check->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'ISBN già presente nel catalogo.'], JSON_PRETTY_PRINT);
            exit;
        }

        $copie = 1;
        if (isset($body['copie_totali'])) {
            $copie = (int)$body['copie_totali'];
        }
        if ($copie < 1) {
            $copie = 1;
        }

        $genere  = isset($body['genere'])  && $body['genere']  !== null ? (string)$body['genere']  : '';
        $sinossi = isset($body['sinossi']) && $body['sinossi'] !== null ? (string)$body['sinossi'] : '';
        $editore = isset($body['editore']) && $body['editore'] !== null ? (string)$body['editore'] : '';

        $stmt = $pdo->prepare("
            INSERT INTO libri
                (isbn, titolo, autore, anno_pubbl, genere, sinossi, editore,
                 copie_totali, copie_disponibili)
            VALUES (:isbn, :titolo, :autore, :anno_pubbl, :genere, :sinossi, :editore,
                    :copie_totali, :copie_disponibili)
        ");
        $stmt->bindValue(':isbn', trim((string)$body['isbn']), PDO::PARAM_STR);
        $stmt->bindValue(':titolo', trim((string)$body['titolo']), PDO::PARAM_STR);
        $stmt->bindValue(':autore', trim((string)$body['autore']),PDO::PARAM_STR);
        $stmt->bindValue(':anno_pubbl',(int)$body['anno_pubbl'], PDO::PARAM_INT);
        $stmt->bindValue(':genere',trim($genere), PDO::PARAM_STR);
        $stmt->bindValue(':sinossi',trim($sinossi),PDO::PARAM_STR);
        $stmt->bindValue(':editore',trim($editore), PDO::PARAM_STR);
        $stmt->bindValue(':copie_totali',$copie, PDO::PARAM_INT);
        $stmt->bindValue(':copie_disponibili',$copie, PDO::PARAM_INT);
        $stmt->execute();

        $nuovoId = (int)$pdo->lastInsertId();
        $sel = $pdo->prepare("SELECT * FROM libri WHERE id = :id");
        $sel->bindValue(':id', $nuovoId, PDO::PARAM_INT);
        $sel->execute();
        $nuovo = $sel->fetch();

        http_response_code(201);
        echo json_encode(['success' => true, 'message' => 'Libro inserito nel catalogo.', 'data' => $nuovo], JSON_PRETTY_PRINT);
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

        $cont = file_get_contents('php://input');
        $body = json_decode($cont, true);
        if (!is_array($body) || empty($body)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Nessun campo da aggiornare nel body.'], JSON_PRETTY_PRINT);
            exit;
        }

        $allowed = ['titolo', 'autore', 'anno_pubbl', 'genere', 'sinossi', 'editore', 'copie_totali'];
        $sets    = [];
        $params  = [];

        foreach ($allowed as $campo) {
            if (isset($body[$campo])) {
                $sets[]         = "$campo = :$campo";
                $params[$campo] = $body[$campo];
            }
        }

        if (isset($body['copie_totali'])) {
            $inPrestito = $pdo->prepare(
                "SELECT COUNT(*) FROM prestiti WHERE libro_id = :libro_id AND stato = 'attivo'"
            );
            $inPrestito->bindValue(':libro_id', $id, PDO::PARAM_INT);
            $inPrestito->execute();
            $nprestiti   = (int)$inPrestito->fetchColumn();
            $disponibili = max(0, (int)$body['copie_totali'] - $nprestiti);

            $sets[]                      = "copie_disponibili = :copie_disponibili";
            $params['copie_disponibili'] = $disponibili;
        }

        if (empty($sets)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Nessun campo valido da aggiornare.'], JSON_PRETTY_PRINT);
            exit;
        }

        $sql  = "UPDATE libri SET " . implode(', ', $sets) . " WHERE id = :id";
        $stmt = $pdo->prepare($sql);

        // Campi numerici

        foreach ($params as $key => $value) {
            $type = ($key === 'anno_pubbl' || $key === 'copie_totali' || $key === 'copie_disponibili') ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue(":$key", $value, $type);
        }
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $sel = $pdo->prepare("SELECT * FROM libri WHERE id = :id");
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
            echo json_encode(['success' => false, 'message' => 'Specificare id per eliminare un libro.'], JSON_PRETTY_PRINT);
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

        $inPrestito = $pdo->prepare(
            "SELECT COUNT(*) FROM prestiti WHERE libro_id = :libro_id AND stato = 'attivo'"
        );
        $inPrestito->bindValue(':libro_id', $id, PDO::PARAM_INT);
        $inPrestito->execute();
        if ((int)$inPrestito->fetchColumn() > 0) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "Impossibile eliminare: il libro ha prestiti attivi."], JSON_PRETTY_PRINT);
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