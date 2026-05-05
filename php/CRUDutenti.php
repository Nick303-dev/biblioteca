<?php
require_once __DIR__ . '/conn.php';

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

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
                SELECT u.id, u.nome, u.cognome, u.email,
                       u.data_nascita, u.ruolo, u.attivo, u.data_iscrizione,
                       COUNT(p.id) AS prestiti_attivi
                FROM   utenti u
                LEFT JOIN prestiti p ON p.utente_id = u.id AND p.stato = 'attivo'
                WHERE  u.id = :id
                GROUP BY u.id
            ");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $utente = $stmt->fetch();
            if (!$utente) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => "Utente con id=$id non trovato."], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'message' => 'Utente trovato.', 'data' => $utente], JSON_PRETTY_PRINT);
            exit;
        } else {
            $stmt = $pdo->query("
                SELECT id, nome, cognome, email, ruolo, attivo, data_iscrizione
                FROM   utenti
                ORDER BY cognome, nome
            ");
            $utenti = $stmt->fetchAll();
            echo json_encode([
                'success' => true,
                'message' => 'Lista utenti.',
                'data'    => ['totale' => count($utenti), 'utenti' => $utenti]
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

        $required = ['nome', 'cognome', 'email', 'password', 'data_nascita', 'codice_fiscale'];
        foreach ($required as $field) {
            if (!isset($body[$field]) || $body[$field] === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => "Campo obbligatorio mancante: '$field'"], JSON_PRETTY_PRINT);
                exit;
            }
        }

        if (!preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $body['email'])) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Indirizzo email non valido.'], JSON_PRETTY_PRINT);
            exit;
        }

        $check = $pdo->prepare("SELECT id FROM utenti WHERE email = :email");
        $check->bindValue(':email', strtolower((string)$body['email']), PDO::PARAM_STR);
        $check->execute();
        if ($check->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Email già registrata.'], JSON_PRETTY_PRINT);
            exit;
        }

        $check2 = $pdo->prepare("SELECT id FROM utenti WHERE codice_fiscale = :codice_fiscale");
        $check2->bindValue(':codice_fiscale', strtoupper((string)$body['codice_fiscale']), PDO::PARAM_STR);
        $check2->execute();
        if ($check2->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Codice fiscale già registrato.'], JSON_PRETTY_PRINT);
            exit;
        }

        if (strlen($body['password']) < 8) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'La password deve essere di almeno 8 caratteri.'], JSON_PRETTY_PRINT);
            exit;
        }

        $hash  = password_hash($body['password'], PASSWORD_BCRYPT);
        $ruolo = 'utente';
        if (isset($body['ruolo'])) {
            if ($body['ruolo'] === 'bibliotecario' || $body['ruolo'] === 'admin') {
                $ruolo = $body['ruolo'];
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO utenti
                (nome, cognome, email, password_hash, data_nascita, codice_fiscale, ruolo)
            VALUES (:nome, :cognome, :email, :password_hash, :data_nascita, :codice_fiscale, :ruolo)
        ");
        $stmt->bindValue(':nome',           trim((string)$body['nome']),                          PDO::PARAM_STR);
        $stmt->bindValue(':cognome',        trim((string)$body['cognome']),                       PDO::PARAM_STR);
        $stmt->bindValue(':email',          strtolower(trim((string)$body['email'])),             PDO::PARAM_STR);
        $stmt->bindValue(':password_hash',  $hash,                                                PDO::PARAM_STR);
        $stmt->bindValue(':data_nascita',   $body['data_nascita'],                                PDO::PARAM_STR);
        $stmt->bindValue(':codice_fiscale', strtoupper(trim((string)$body['codice_fiscale'])),    PDO::PARAM_STR);
        $stmt->bindValue(':ruolo',          $ruolo,                                               PDO::PARAM_STR);
        $stmt->execute();

        $nuovoId = (int)$pdo->lastInsertId();
        $sel = $pdo->prepare("
            SELECT id, nome, cognome, email, ruolo, attivo, data_iscrizione
            FROM utenti WHERE id = :id
        ");
        $sel->bindValue(':id', $nuovoId, PDO::PARAM_INT);
        $sel->execute();
        $nuovo = $sel->fetch();

        http_response_code(201);
        echo json_encode(['success' => true, 'message' => 'Utente registrato con successo.', 'data' => $nuovo], JSON_PRETTY_PRINT);
        exit;
        break;

    // UPDATE
    case 'PUT':
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Specificare ?id=N per aggiornare un utente.'], JSON_PRETTY_PRINT);
            exit;
        }

        $check = $pdo->prepare("SELECT id FROM utenti WHERE id = :id");
        $check->bindValue(':id', $id, PDO::PARAM_INT);
        $check->execute();
        if (!$check->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Utente con id=$id non trovato."], JSON_PRETTY_PRINT);
            exit;
        }

        $cont  = file_get_contents('php://input');
        $body = json_decode($cont, true);
        if (!is_array($body)) {
            $body = [];
        }

        $allowed = ['nome', 'cognome', 'email', 'data_nascita', 'ruolo', 'attivo'];
        $sets    = [];
        $params  = [];

        foreach ($allowed as $field) {
            if (isset($body[$field])) {
                // Regex per validare email
                if ($field === 'email' && !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $body[$field])) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'message' => 'Indirizzo email non valido.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $sets[]         = "$field = :$field";
                $params[$field] = $body[$field];
            }
        }

        if (!empty($body['password'])) {
            if (strlen($body['password']) < 8) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'La password deve essere di almeno 8 caratteri.'], JSON_PRETTY_PRINT);
                exit;
            }
            $sets[]                    = "password_hash = :password_hash";
            $params['password_hash']   = password_hash($body['password'], PASSWORD_BCRYPT);
        }

        if (empty($sets)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Nessun campo valido da aggiornare.'], JSON_PRETTY_PRINT);
            exit;
        }

        $sql = "UPDATE utenti SET ";

        $primo = true;
        foreach ($sets as $element) {
            if (!$primo) {
                $sql .= ", " . $element;
            } else {
                $sql .= $element;
                $primo = false;
            }
        }

        $sql .= " WHERE id = :id";
        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $type = ($key === 'attivo') ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue(":$key", $value, $type);
        }
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $sel = $pdo->prepare("
            SELECT id, nome, cognome, email, ruolo, attivo, data_iscrizione
            FROM utenti WHERE id = :id
        ");
        $sel->bindValue(':id', $id, PDO::PARAM_INT);
        $sel->execute();
        $aggiornato = $sel->fetch();

        echo json_encode(['success' => true, 'message' => 'Utente aggiornato.', 'data' => $aggiornato], JSON_PRETTY_PRINT);
        exit;
        break;

    // DELETE
    case 'DELETE':
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Specificare ?id=N per disattivare un utente.'], JSON_PRETTY_PRINT);
            exit;
        }

        $check = $pdo->prepare("SELECT id, attivo FROM utenti WHERE id = :id");
        $check->bindValue(':id', $id, PDO::PARAM_INT);
        $check->execute();
        $utente = $check->fetch();
        if (!$utente) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Utente con id=$id non trovato."], JSON_PRETTY_PRINT);
            exit;
        }
        if (!$utente['attivo']) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Utente già disattivato.'], JSON_PRETTY_PRINT);
            exit;
        }

        $inPrestito = $pdo->prepare(
            "SELECT COUNT(*) FROM prestiti WHERE utente_id = :utente_id AND stato = 'attivo'"
        );
        $inPrestito->bindValue(':utente_id', $id, PDO::PARAM_INT);
        $inPrestito->execute();
        if ((int)$inPrestito->fetchColumn() > 0) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "Impossibile disattivare: l'utente ha prestiti attivi."], JSON_PRETTY_PRINT);
            exit;
        }

        $stmt = $pdo->prepare("UPDATE utenti SET attivo = 0 WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        echo json_encode(['success' => true, 'message' => "Utente id=$id disattivato."], JSON_PRETTY_PRINT);
        exit;
        break;

    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Metodo HTTP non supportato.'], JSON_PRETTY_PRINT);
        exit;
}