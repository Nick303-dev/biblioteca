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

const SQL_BASE = "
    SELECT p.id, p.data_prestito, p.data_scadenza, p.data_restituzione, p.stato,
           u.id AS utente_id, u.nome, u.cognome, u.email,
           l.id AS libro_id, l.titolo, l.autore, l.isbn
    FROM   prestiti p
    JOIN   utenti u ON u.id = p.utente_id
    JOIN   libri  l ON l.id = p.libro_id
";

switch ($method) {

    // READ
    case 'GET':
        if ($id) {
            $stmt = $pdo->prepare(SQL_BASE . " WHERE p.id = :id");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $prestito = $stmt->fetch();
            if (!$prestito) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => "Prestito con id=$id non trovato."], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'message' => 'Prestito trovato.', 'data' => $prestito], JSON_PRETTY_PRINT);
            exit;

        } elseif (!empty($_GET['utente_id'])) {
            $uid  = (int)$_GET['utente_id'];
            $stmt = $pdo->prepare(SQL_BASE . " WHERE p.utente_id = :utente_id ORDER BY p.data_prestito DESC");
            $stmt->bindValue(':utente_id', $uid, PDO::PARAM_INT);
            $stmt->execute();
            $lista = $stmt->fetchAll();
            echo json_encode([
                'success' => true,
                'message' => 'Prestiti utente.',
                'data'    => ['totale' => count($lista), 'prestiti' => $lista]
            ], JSON_PRETTY_PRINT);
            exit;

        } else {
            $stato = null;
            if (isset($_GET['stato'])) {
                $stato = $_GET['stato'];
            }
            $sql    = SQL_BASE;
            $params = [];
            if ($stato && ($stato === 'attivo' || $stato === 'restituito' || $stato === 'scaduto')) {
                $sql .= " WHERE p.stato = :stato";
                $params['stato'] = $stato;
            }
            $sql .= " ORDER BY p.data_scadenza ASC";

            $stmt = $pdo->prepare($sql);
            if (!empty($params['stato'])) {
                $stmt->bindValue(':stato', $params['stato'], PDO::PARAM_STR);
            }
            $stmt->execute();
            $lista = $stmt->fetchAll();
            echo json_encode([
                'success' => true,
                'message' => 'Lista prestiti.',
                'data'    => ['totale' => count($lista), 'prestiti' => $lista]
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

        $required = ['utente_id', 'libro_id'];
        foreach ($required as $campo) {
            if (!isset($body[$campo]) || $body[$campo] === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => "Campo obbligatorio mancante: '$campo'"], JSON_PRETTY_PRINT);
                exit;
            }
        }

        $uid = (int)$body['utente_id'];
        $lid = (int)$body['libro_id'];

        // Verifica utente attivo
        $uStmt = $pdo->prepare("SELECT id, attivo FROM utenti WHERE id = :id");
        $uStmt->bindValue(':id', $uid, PDO::PARAM_INT);
        $uStmt->execute();
        $utente = $uStmt->fetch();
        if (!$utente) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Utente id=$uid non trovato."], JSON_PRETTY_PRINT);
            exit;
        }
        if (!$utente['attivo']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Utente disattivato: impossibile creare prestiti.'], JSON_PRETTY_PRINT);
            exit;
        }

        // Verifica libro e disponibilità
        $lStmt = $pdo->prepare("SELECT id, titolo, copie_disponibili FROM libri WHERE id = :id");
        $lStmt->bindValue(':id', $lid, PDO::PARAM_INT);
        $lStmt->execute();
        $libro = $lStmt->fetch();
        if (!$libro) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Libro id=$lid non trovato."], JSON_PRETTY_PRINT);
            exit;
        }
        if ($libro['copie_disponibili'] < 1) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "Nessuna copia disponibile per '{$libro['titolo']}'."], JSON_PRETTY_PRINT);
            exit;
        }

        // Limite 3 prestiti attivi per utente
        $attivi = $pdo->prepare(
            "SELECT COUNT(*) FROM prestiti WHERE utente_id = :utente_id AND stato = 'attivo'"
        );
        $attivi->bindValue(':utente_id', $uid, PDO::PARAM_INT);
        $attivi->execute();
        if ((int)$attivi->fetchColumn() >= 3) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "Limite raggiunto: l'utente ha già 3 prestiti attivi."], JSON_PRETTY_PRINT);
            exit;
        }

        // Blocca se ci sono prestiti scaduti
        $scaduti = $pdo->prepare(
            "SELECT COUNT(*) FROM prestiti WHERE utente_id = :utente_id AND stato = 'scaduto'"
        );
        $scaduti->bindValue(':utente_id', $uid, PDO::PARAM_INT);
        $scaduti->execute();
        if ((int)$scaduti->fetchColumn() > 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => "L'utente ha prestiti scaduti non restituiti: impossibile procedere."], JSON_PRETTY_PRINT);
            exit;
        }

        $oggi   = date('Y-m-d');
        $durata = 30;
        if (isset($body['durata_giorni'])) {
            $durata = (int)$body['durata_giorni'];
        }
        $scad = $durata > 0 ? date('Y-m-d', strtotime("+$durata days")) : date('Y-m-d', strtotime('+30 days'));

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("
                INSERT INTO prestiti (utente_id, libro_id, data_prestito, data_scadenza)
                VALUES (:utente_id, :libro_id, :data_prestito, :data_scadenza)
            ");
            $ins->bindValue(':utente_id', $uid, PDO::PARAM_INT);
            $ins->bindValue(':libro_id', $lid, PDO::PARAM_INT);
            $ins->bindValue(':data_prestito', $oggi, PDO::PARAM_STR);
            $ins->bindValue(':data_scadenza', $scad, PDO::PARAM_STR);
            $ins->execute();
            $nuovoId = (int)$pdo->lastInsertId();

            $upd = $pdo->prepare(
                "UPDATE libri SET copie_disponibili = copie_disponibili - 1 WHERE id = :id"
            );
            $upd->bindValue(':id', $lid, PDO::PARAM_INT);
            $upd->execute();

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Errore durante la creazione del prestito: ' . $e->getMessage()], JSON_PRETTY_PRINT);
            exit;
        }

        $nuovo = $pdo->prepare(SQL_BASE . " WHERE p.id = :id");
        $nuovo->bindValue(':id', $nuovoId, PDO::PARAM_INT);
        $nuovo->execute();
        http_response_code(201);
        echo json_encode(['success' => true, 'message' => 'Prestito registrato.', 'data' => $nuovo->fetch()], JSON_PRETTY_PRINT);
        exit;
        break;

    // UPDATE
    case 'PUT':
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Specificare id per aggiornare un prestito.'], JSON_PRETTY_PRINT);
            exit;
        }

        $pStmt = $pdo->prepare("SELECT * FROM prestiti WHERE id = :id");
        $pStmt->bindValue(':id', $id, PDO::PARAM_INT);
        $pStmt->execute();
        $prestito = $pStmt->fetch();
        if (!$prestito) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Prestito con id=$id non trovato."], JSON_PRETTY_PRINT);
            exit;
        }

        $cont  = file_get_contents('php://input');
        $body = json_decode($cont, true);
        if (!is_array($body)) {
            $body = [];
        }

        // Restituzione
        if (!empty($body['restituito']) && $body['restituito'] == true) {
            if ($prestito['stato'] === 'restituito') {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Libro già restituito.'], JSON_PRETTY_PRINT);
                exit;
            }
            $oggi = date('Y-m-d');
            $pdo->beginTransaction();
            try {
                $upd = $pdo->prepare("
                    UPDATE prestiti
                    SET stato = 'restituito', data_restituzione = :data_restituzione
                    WHERE id = :id
                ");
                $upd->bindValue(':data_restituzione', $oggi, PDO::PARAM_STR);
                $upd->bindValue(':id',                $id,   PDO::PARAM_INT);
                $upd->execute();

                $updLibro = $pdo->prepare(
                    "UPDATE libri SET copie_disponibili = copie_disponibili + 1 WHERE id = :id"
                );
                $updLibro->bindValue(':id', $prestito['libro_id'], PDO::PARAM_INT);
                $updLibro->execute();

                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Errore durante la restituzione: ' . $e->getMessage()], JSON_PRETTY_PRINT);
                exit;
            }
            $agg = $pdo->prepare(SQL_BASE . " WHERE p.id = :id");
            $agg->bindValue(':id', $id, PDO::PARAM_INT);
            $agg->execute();
            echo json_encode(['success' => true, 'message' => 'Restituzione registrata.', 'data' => $agg->fetch()], JSON_PRETTY_PRINT);
            exit;
        }

        // Segna come scaduto
        if (!empty($body['stato']) && $body['stato'] === 'scaduto') {
            $upd = $pdo->prepare("UPDATE prestiti SET stato = 'scaduto' WHERE id = :id");
            $upd->bindValue(':id', $id, PDO::PARAM_INT);
            $upd->execute();

            $agg = $pdo->prepare(SQL_BASE . " WHERE p.id = :id");
            $agg->bindValue(':id', $id, PDO::PARAM_INT);
            $agg->execute();
            echo json_encode(['success' => true, 'message' => 'Prestito segnato come scaduto.', 'data' => $agg->fetch()], JSON_PRETTY_PRINT);
            exit;
        }

        // Aggiornamento data scadenza
        if (!empty($body['data_scadenza'])) {
            $upd = $pdo->prepare("UPDATE prestiti SET data_scadenza = :data_scadenza WHERE id = :id");
            $upd->bindValue(':data_scadenza', $body['data_scadenza'], PDO::PARAM_STR);
            $upd->bindValue(':id',            $id,                   PDO::PARAM_INT);
            $upd->execute();

            $agg = $pdo->prepare(SQL_BASE . " WHERE p.id = :id");
            $agg->bindValue(':id', $id, PDO::PARAM_INT);
            $agg->execute();
            echo json_encode(['success' => true, 'message' => 'Data scadenza aggiornata.', 'data' => $agg->fetch()], JSON_PRETTY_PRINT);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Nessuna operazione valida specificata nel body.'], JSON_PRETTY_PRINT);
        exit;
        break;

    // DELETE
    case 'DELETE':
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Specificare id per eliminare un prestito.'], JSON_PRETTY_PRINT);
            exit;
        }

        $pStmt = $pdo->prepare("SELECT * FROM prestiti WHERE id = :id");
        $pStmt->bindValue(':id', $id, PDO::PARAM_INT);
        $pStmt->execute();
        $prestito = $pStmt->fetch();
        if (!$prestito) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => "Prestito con id=$id non trovato."], JSON_PRETTY_PRINT);
            exit;
        }
        if ($prestito['stato'] === 'attivo') {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => "Impossibile eliminare un prestito attivo: registrare prima la restituzione."], JSON_PRETTY_PRINT);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM prestiti WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        echo json_encode(['success' => true, 'message' => "Prestito id=$id eliminato."], JSON_PRETTY_PRINT);
        exit;
        break;

    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Metodo non supportato.'], JSON_PRETTY_PRINT);
        exit;
}