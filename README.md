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

## Docker

Das Image `ghcr.io/svenpaush/inventar` enthält nginx und PHP-FPM und nutzt die **vorhandene** MariaDB. In `docker-compose.yml` ist dafür der Socket des Hosts eingebunden. MariaDB muss also nicht im Netzwerk erreichbar sein, und der bisherige Datenbankbenutzer (`...@'localhost'`) funktioniert weiter.

1. `docker-compose.yml` in einen eigenen Ordner **außerhalb** des Webverzeichnisses legen und `PUBLIC_URL`, `DB_NAME` und `DB_USER` anpassen.
2. Daneben eine Datei `.env` mit den Passwörtern anlegen:
   ```
   DB_PASS=ihr_passwort
   ADMIN_MODE_PASSWORD=sicheres_passwort
   ```
3. `docker compose up -d` starten. Die App läuft auf Port 8081, davor gehört ein Reverse Proxy mit HTTPS und eigener Subdomain. Ein Betrieb als Unterordner ist mit dem Image nicht vorgesehen.
4. Nur bei einer neuen Datenbank: `/install.php` aufrufen, danach mit `admin`/`admin` anmelden und das Passwort ändern.

Läuft MariaDB auf einem anderen Rechner, `DB_HOST` auf dessen Adresse setzen und den Eintrag unter `volumes` entfernen.

| Variable | Standard | Bedeutung |
|---|---|---|
| `PUBLIC_URL` | | Öffentliche Adresse, nötig für SSO |
| `DB_HOST`, `DB_PORT` | `localhost`, `3306` | `localhost` benutzt den Socket |
| `DB_NAME`, `DB_USER`, `DB_PASS` | `inventar`, `inventar_user`, leer | Zugang zur Datenbank |
| `ADMIN_MODE_PASSWORD` | | Ohne Wert bleibt der Admin-Modus aus |
| `APP_NAME`, `TZ` | `Haushalts-Inventar`, `Europe/Berlin` | Titel und Zeitzone |

## SSO mit EGroupware

1. In EGroupware unter *Admin → Anwendungen → OpenID / OAuth2 server → Clients* einen Client anlegen: Kennung `inventar`, ein langes zufälliges Geheimnis, Verfahren *Authorization Code*, Scopes *OpenID*, *E-Mail*, *profile*.
2. Als Weiterleitungsadresse `PUBLIC_URL` plus `/sso.php` eintragen, zum Beispiel `https://inventar.example.org/sso.php`.
3. Diese Werte setzen, bei Docker unter `environment`, sonst als `define(...)` in `config.php` (Vorlage in `config_template.php`):
   - `PUBLIC_URL`, zum Beispiel `https://inventar.example.org`
   - `OIDC_EGROUPWARE_URL`, zum Beispiel `https://egw.example.org/egroupware`
   - `OIDC_CLIENT_ID` und `OIDC_CLIENT_SECRET`

Die nötige Datenbankspalte wird beim ersten SSO-Login automatisch ergänzt. Das lokale Login bleibt erhalten.

**Welches Konto?** Beim ersten SSO-Login wird ein vorhandenes Konto mit derselben E-Mail-Adresse verknüpft, sonst eines mit demselben Benutzernamen (nicht bei Administratoren oder abweichender E-Mail-Adresse). Gibt es keines, entsteht ein neues Konto mit der Rolle *Benutzer*. Danach zählt nur noch die feste ID vom SSO-Server.

| Variable | Standard | Bedeutung |
|---|---|---|
| `OIDC_AUTO_CREATE` | `true` | Unbekannte Benutzer automatisch anlegen |
| `OIDC_LINK_EMAIL`, `OIDC_LINK_USERNAME` | `true` | Vorhandene Konten verknüpfen |
| `OIDC_ADMIN_GROUP` | | Mitglieder dieser Gruppe werden Administrator, alle anderen verlieren die Rolle beim SSO-Login. Dafür in EGroupware und in `OIDC_SCOPES` zusätzlich `groups` freigeben. |
| `OIDC_SCOPES` | `openid,profile,email` | Angeforderte Scopes |
| `OIDC_NAME` | `EGroupware` | Beschriftung des Login-Buttons |
| `OIDC_REDIRECT_URL` | `PUBLIC_URL/sso.php` | Weiterleitungsadresse überschreiben |
| `OIDC_AUTH_URL`, `OIDC_TOKEN_URL`, `OIDC_USERINFO_URL` | | Endpunkte eines anderen OAuth2-Servers |

**Sicherheit:** Wer beim SSO-Server eine fremde E-Mail-Adresse eintragen kann, kann ein noch nicht verknüpftes Konto übernehmen. Wenn das möglich ist, `OIDC_LINK_EMAIL=false` setzen. Soll nicht jeder EGroupware-Benutzer Zugriff bekommen, `OIDC_AUTO_CREATE=false` setzen und die Konten vorher anlegen.

Schlägt ein Login fehl, steht der Grund in den Zeilen mit `sso:` im Log (`docker logs inventar` oder PHP-Fehlerlog).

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
