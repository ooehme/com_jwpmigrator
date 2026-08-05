# Joomla WordPress Migrator

Joomla-6-Administratorkomponente für den schrittweisen Transfer von Beiträgen und Medien an die WordPress-REST-API.

- Projektseite: [oliveroehme.de/werkzeuge/com_jwomigrator](https://oliveroehme.de/werkzeuge/com_jwomigrator)
- Autor: [Oliver Oehme](https://oliveroehme.de)
- Lizenz: GPL-3.0-or-later

## Funktionen

- vollständige Artikel- und Medienvorschau vor dem Transfer
- WordPress-Anmeldung mit Anwendungspasswort
- frei wählbarer WordPress-Autor
- Übertragung eines Beitrags pro Anfrage
- Hauptbild, Introbild oder erstes Inhaltsbild als WordPress-Beitragsbild
- Wiederaufnahme unterbrochener Aufträge
- Abschlussbericht mit übersprungenen Joomla-IDs, Titeln und Gründen
- automatische Joomla-Updates über den GitHub-Releasefeed

## Installation

Das Paket `com_jwpmigrator-<version>.zip` aus dem gewünschten [GitHub-Release](https://github.com/ooehme/com_jwpmigrator/releases) herunterladen und in Joomla unter **System → Erweiterungen → Installieren** hochladen.

Danach werden neue Versionen über **System → Aktualisierung → Erweiterungen** angeboten.

## Struktur

```text
src/admin/
  media/                         Browserlogik
  src/Controller/                Joomla-Controller
  src/Service/Migration/         Artikeldaten, Vorschau und Medienauflösung
  src/Service/WordPress/         WordPress-REST-Client
  tmpl/                          Administrator-Oberfläche
tools/
  src/                           Paketbau und Validierung
  build.php                      plattformunabhängiger Build-Einstieg
.github/workflows/release.yml    Releasebau für Versions-Tags
jwpmigrator.xml                  Joomla-Installationsmanifest
updates.xml                      Joomla-Updatefeed
```

## Lokal bauen

Voraussetzungen: PHP 8.3 oder neuer und `ext-zip`.

```powershell
.\build.ps1
```

Das geprüfte Installationspaket wird unter `dist/` abgelegt.

## Release erstellen

1. Version in `jwpmigrator.xml` und `updates.xml` erhöhen.
2. Download-URL in `updates.xml` auf dieselbe Version setzen.
3. Änderungen nach `main` übertragen.
4. Passenden Tag pushen, beispielsweise `v1.3.0`.

Der GitHub-Workflow prüft die PHP-Dateien, baut das Joomla-Paket und veröffentlicht es automatisch als Release-Asset. Stimmen Tag und Manifestversion nicht überein, bricht der Build ab.
