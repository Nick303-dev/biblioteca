CREATE DATABASE biblionet;
 
USE biblionet;
CREATE TABLE IF NOT EXISTS utenti (
    id            INT          AUTO_INCREMENT PRIMARY KEY,
    nome          VARCHAR(100) NOT NULL,
    cognome       VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    data_nascita  DATE         NOT NULL,
    codice_fiscale VARCHAR(16) NOT NULL UNIQUE,
    ruolo         VARCHAR(20) NOT NULL DEFAULT 'utente',
    attivo        TINYINT(1)   NOT NULL DEFAULT 1,
    data_iscrizione DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS libri (
    id            INT          AUTO_INCREMENT PRIMARY KEY,
    isbn          VARCHAR(20)  NOT NULL UNIQUE,
    titolo        VARCHAR(255) NOT NULL,
    autore        VARCHAR(255) NOT NULL,
    anno_pubbl    YEAR         NOT NULL,
    genere        VARCHAR(100),
    sinossi       TEXT,
    editore       VARCHAR(150),
    copie_totali  INT          NOT NULL DEFAULT 1,
    copie_disponibili INT      NOT NULL DEFAULT 1,
    data_inserimento DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS prestiti (
    id            INT          AUTO_INCREMENT PRIMARY KEY,
    utente_id     INT          NOT NULL,
    libro_id      INT          NOT NULL,
    data_prestito DATE         NOT NULL,
    data_scadenza DATE         NOT NULL,
    data_restituzione DATE     NULL,
    stato         VARCHAR(20) NOT NULL DEFAULT 'attivo',
    FOREIGN KEY (utente_id) REFERENCES utenti(id)  ON DELETE CASCADE,
    FOREIGN KEY (libro_id)  REFERENCES libri(id)   ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS prenotazioni (
    id            INT          AUTO_INCREMENT PRIMARY KEY,
    utente_id     INT          NOT NULL,
    libro_id      INT          NOT NULL,
    data_prenotazione DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    data_scadenza_ritiro DATE  NOT NULL,
    stato         VARCHAR(20) NOT NULL DEFAULT 'confermata',
    FOREIGN KEY (utente_id) REFERENCES utenti(id)  ON DELETE CASCADE,
    FOREIGN KEY (libro_id)  REFERENCES libri(id)   ON DELETE CASCADE
);
