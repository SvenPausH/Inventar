# Haushalts-Inventar

PHP-basiertes Inventarverwaltungssystem für Haushaltsgeräte mit MySQL/MariaDB.

## Voraussetzungen
- PHP 8.0+ mit PDO-MySQL
- MySQL 5.7+ / MariaDB 10.3+
- Webserver (Apache / Nginx)

## Installation

### 1. Dateien hochladen
Alle Dateien in ein Web-Verzeichnis hochladen (z.B. `/var/www/html/inventar/`).

### 2. Konfiguration anpassen (`config.php`)
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'inventar');
define('DB_USER', 'inventar_user');
define('DB_PASS', 'ihr_passwort');
define('ADMIN_MODE_PASSWORD', 'sicheres_passwort');  // ÄNDERN!
define('BASE_URL', '/inventar');  // Unterverzeichnis oder '' für root
```

### 3. MySQL-Benutzer anlegen
```sql
CREATE USER 'inventar_user'@'localhost' IDENTIFIED BY 'ihr_passwort';
GRANT ALL PRIVILEGES ON inventar.* TO 'inventar_user'@'localhost';
FLUSH PRIVILEGES;
```

### 4. Datenbank erstellen
`http://ihre-domain.de/inventar/install.php` aufrufen und auf "Datenbank erstellen" klicken.

## Dateistruktur
```
inventar/
├── config.php              Konfiguration
├── install.php             Setup / Datenbankinstallation
├── index.php               Dashboard
├── geraete.php             Geräteverwaltung (Liste, Neu, Bearbeiten)
├── geraete_detail.php      Gerät-Detail + Geräthistorie
├── raeume.php              Raumverwaltung
├── buchung.php             Standort-Buchung
├── lager.php               Lager-Übersicht
├── includes/
│   ├── db.php              Datenbankverbindung (PDO)
│   ├── functions.php       Hilfsfunktionen
│   ├── header.php          Navigation / Header
│   └── footer.php          Footer + Modals
└── assets/
    ├── style.css           Stylesheet (Dark Theme)
    └── app.js              JavaScript
```

## Funktionen

### Geräte
- Erfassung mit Inventarnummer (unique), Paperless-ASN, Belegnummer, Typ, Kaufdatum, Garantiezeit, Verkäufer, MAC/IP, Seriennummer
- Defekt-Kennzeichen + Ausmusterungsdatum
- Geräthistorie: beliebige Ereigniseinträge mit Datum
- Garantie-Laufzeit-Warnung (Dashboard: bald ablaufende Garantien)

### Räume
- Räume nach Etage verwalten
- Geräteanzahl pro Raum

### Buchung / Standort
- Gerät einbuchen (Lager → Raum)
- Gerät ausbuchen (Raum → Lager)
- Vollständige Standorthistorie (wann war das Gerät wo)
- **Admin-Modus**: Buchungsdatum manuell setzen (z.B. zur Datennachpflege)

### Lager
- Filterbares Lager mit allen verfügbaren Geräten
- Direktbuchung aus der Lageransicht

## Admin-Modus
Im Admin-Modus kann das Buchungsdatum frei gesetzt werden. Aktivierung über:
- Navbar → "⚙ Admin" → Passwort eingeben (aus `config.php`)
- Deaktivierung: Navbar → "⚙ Admin" → "Deaktivieren"

## Sicherheitshinweise
- CSRF-Schutz auf allen Formularen
- PDO Prepared Statements (SQL-Injection-Schutz)
- `install.php` sperrt sich, sobald Benutzer existieren; danach nur noch für angemeldete Administratoren
- `.htaccess` blockiert interne Dateien wie `.git`, Konfigurationsvorlagen und SQL (Apache mit `AllowOverride All`)
- Standard-Login `admin`/`admin` nach der ersten Anmeldung ändern
- Admin-Passwort in `config.php` ändern
