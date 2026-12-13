# WP Small Business

Ein WordPress-/WooCommerce-Plugin für die laufende Vorbereitung der Buchhaltung kleiner Onlineshops.

> **Wichtiger Hinweis:** WP Small Business befindet sich in einer frühen Testphase. Die Berechnungs-, Buchungs- und Auswertungslogik wurde bislang **nicht** durch eine Steuerberatung oder andere fachkundige Stelle buchhalterisch geprüft. Das Plugin ersetzt keine steuerliche Beratung, keine rechtsverbindliche Archivierung und keine abschließende EÜR-Prüfung.

## Über das Projekt

Das Plugin entstand unter anderem aus dem Interesse an KI-gestützter Softwareentwicklung und dem Bedarf, die Buchhaltung eines kleinen Shops direkt und mit möglichst wenig Medienbrüchen vorzubereiten.

Viele vorhandene Buchhaltungssysteme bieten wichtige Funktionen gerade für kleine Shops nur über kostenpflichtige Abonnements an. Kostenlose Programme zur Vorbereitung einer Einnahmenüberschussrechnung können zwar eine Alternative sein, erfordern häufig jedoch viele manuelle Schritte, bis WooCommerce-Verkäufe zuverlässig übertragen sind. CSV-Importe benötigen zusätzliche Einstellungen und laufende Pflege. Zudem sind viele dieser Anwendungen eher auf eine einzelne Person und einen lokalen PC-Client ausgerichtet, was die dezentrale Zusammenarbeit mehrerer Benutzer erschwert.

Da WooCommerce bereits als Shopsystem verwendet wird, lag es nahe, eine Buchhaltungsfunktion direkt in WordPress zu integrieren. Die WooCommerce-Bestellungen, Eingangsbelege, Kontenzuordnungen und Auswertungen können dadurch in einer gemeinsamen Oberfläche vorbereitet und von mehreren berechtigten WordPress-Benutzern bearbeitet werden.

Für die Buchhaltung werden außerdem buchungsbezogene und reproduzierbare Rechnungen benötigt. Deshalb enthält das Plugin eine PDF-Rechnungserzeugung mit bearbeitbaren Vorlagen sowie eine getrennte Behandlung von Stornobelegen.

## Aktueller Umfang

### Ausgangsrechnungen

- Übersicht über WooCommerce-Bestellungen und Bestellstatus
- Konfigurierbare WooCommerce-Status für die Bilanzierung
- Erzeugung und geschützter Download von Rechnungs-PDFs
- Eigener, nachvollziehbarer Rechnungsnummernkreis
- Manuelle Auswahl des Einnahmenkontos je Bestellung
- Rechnungsmetadaten und Aktionen in der WooCommerce-Bestellbearbeitung
- Optionaler Versand der Rechnung als E-Mail-Anhang
- Separate Stornonummern und Stornobelege für WooCommerce-Erstattungen

![Übersicht der Ausgangsrechnungen](assets/screenshots/ausgangsrechnungen.png)

### PDF-Rechnungen und Vorlagen

- Bearbeitbare HTML-Vorlagen
- Live-Vorschau und echte PDF-Vorschau
- Konfigurierbare Rechnungstitel, Stornobeleg-Titel, Kopf- und Fußtexte
- Rechnungslogo und Bank-/Firmendaten
- A4-Layout auf Basis von Dompdf
- Versandkosten als eigene Position
- Gemeinsames Datumsformat für Rechnungs- und Stornobelege

![PDF-Rechnungsvorlage und Vorschau](assets/screenshots/einstellungen.png)

### Eingangsbelege und Ausgaben

- Erfassung, Bearbeitung und paginierte Suche von Eingangsrechnungen
- Dauerhafte interne Belegnummern im Format `EB-000001`
- Aktives Buchungskonto und optionale Steuerkonten
- Externe Lieferantenbelegnummer, Beschreibung, Betrag und Zahlungsstatus
- Separates Zahlungsdatum
- Upload von PDF-, JPG-, PNG- und WebP-Dateien
- Geschützte Ablage außerhalb der regulären WordPress-Mediathek
- Geschützter Einzel- und ZIP-Download der Belege
- Storno mit Bestätigung und gesperrter weiterer Bearbeitung

![Übersicht und Verwaltung von Eingangsrechnungen](assets/screenshots/eingangsrechnung.png)

### Aufteilung und Abschreibung

- Aufteilung eines Eingangsbelegs in mehrere buchhalterische Anteile
- Separate Erfassung von Netto- und Steuerbeträgen
- Manuelle Erfassung abschreibungsfähiger Anteile
- Lineare Verteilung über konfigurierbare Nutzungsmonate
- Restcent-Zuweisung an den letzten Anteil beziehungsweise Monat
- Nachvollziehbare Monatspläne mit Quellbeleg und Konto
- Keine eigene `EB-...`-Nummer für Aufteilungsanteile oder Abschreibungsfälle

![Abschreibungsübersicht mit Monatsplan](assets/screenshots/abschreibungsberechnung.png)

### Journal

- Read-only-Ansicht für Verkäufe, Rückerstattungen, Eingangsbelege und monatliche Abschreibungen
- Filter nach Zeitraum, Konto, Art und Status
- Vollständige Summen unabhängig von der aktuellen Pagination
- Drill-down-Links zu den zugrunde liegenden Datensätzen
- Sichtbare stornierte oder anderweitig markierte Vorgänge

![Journal mit Filtern, Summen und Einträgen](assets/screenshots/journal.png)

### EÜR-Datenaufbereitung

- Auswahl eines frei wählbaren Zeitraums
- Konsolidierte Vorschau von Einnahmen, Erstattungen und Ausgaben
- Berücksichtigung verifizierter WooCommerce-Zahlungsdaten
- Separate Darstellung von Rückerstattungen
- Auswertung aufgeteilter Belege und gespeicherter Abschreibungs-Monatspläne
- Geschützter PDF-Export über die vorhandene Dompdf-Pipeline
- Kennzeichnung von Datenlücken und nicht erfassten Werten

Der EÜR-Export ist ausdrücklich eine vorbereitende interne Auswertung und keine amtliche Anlage EÜR oder steuerlich geprüfte Zuordnung.

### Einstellungen und Kontenverwaltung

- Zentrale Verwaltung von Firma, PDF-Rechnungen, Nummernkreisen, Konten und Ausgangsrechnungen
- Import des ersten verfügbaren WooCommerce-BACS-Bankkontos in das Firmenformular
- Persistente Konten mit Aktivstatus und optionalen Steuerkonto-Verknüpfungen
- Aktivieren, Deaktivieren, Bearbeiten und Löschen mit serverseitiger Validierung
- Clientseitige Hinweisprüfung für IBAN-Eingaben

## Voraussetzungen

Aktueller Dokumentationsstand:

- WordPress 6.0 oder neuer
- PHP 7.4 oder neuer
- WooCommerce
- Dompdf über einen lokal oder durch ein anderes Plugin verfügbaren Autoloader
- PHP-Erweiterung `ZipArchive` für den gemeinsamen ZIP-Download von Belegen
- Ein Serverdateisystem, auf dem geschützte Upload-Verzeichnisse angelegt werden können

Für produktive Rechnungs- und Buchhaltungsprozesse sollten WordPress, WooCommerce, PHP, Dompdf und die Serverkonfiguration zunächst in einer separaten Testinstallation geprüft werden. 

## Installation

1. Den Plugin-Ordner `wp-small-business` in `wp-content/plugins/` ablegen.
2. Das Plugin im WordPress-Backend unter **Plugins** aktivieren.
3. Die Installation nur mit einer aktivierten und funktionsfähigen WooCommerce-Umgebung verwenden.
4. Unter **WP Small Business → Einstellungen** zunächst Firma, Nummernkreise, Konten und Rechnungsvorlage konfigurieren.
5. Die PDF-Erzeugung mit einer Testbestellung überprüfen.
6. Vor produktiver Nutzung Backup-, Berechtigungs-, Aufbewahrungs- und Archivierungsregeln für die Installation festlegen.

PDF- und ZIP-Funktionen können abhängig von den auf dem Server verfügbaren Erweiterungen eingeschränkt sein. Fehlende PDF-Unterstützung wird im Backend als Fehler gemeldet.

## Sicherheit und Berechtigungen

- Zustandsändernde Verwaltungsaktionen verwenden POST-Anfragen, Nonces, Capability-Prüfungen sowie serverseitige Validierung.
- Eingangsbelege und ausgestellte PDFs werden nicht direkt aus öffentlichen Upload-Verzeichnissen verlinkt.
- Downloads erfolgen über geschützte Handler im WordPress-Backend.
- Für Kunden- und Gastzugriffe auf Stornobelege gelten Bestellbesitz beziehungsweise Bestellschlüssel.
- Rechnungs- und Stornonummern werden nicht durch nachträgliches Bearbeiten oder Löschen stillschweigend neu vergeben.

## Teststatus und fachliche Grenzen

Das Plugin ist eine **Testversion** und derzeit nicht für eine ungeprüfte produktive Buchhaltung freigegeben. Insbesondere wurden folgende Punkte noch nicht abschließend fachlich oder rechtlich verifiziert:

- steuerrechtliche Korrektheit der Buchungen und Kontenzuordnungen
- formale und materielle Anforderungen an Rechnungen und Stornobelege
- EÜR-Berechnung und Zuordnung zu amtlichen Kennziffern
- AfA-, GWG-, Umsatzsteuer- und Vorsteuerbehandlung
- gesetzliche Aufbewahrungs- und Archivierungsanforderungen
- Umgang mit Zahlungs- und Cashflow-Zeiträumen bei Eingangsbelegen
- Vollständigkeit bei Sonderfällen, Teilzahlungen und abweichenden Shop-Prozessen

Die Ergebnisse sollten daher ausschließlich zu Testzwecken und als Arbeitsgrundlage genutzt und vor einer steuerlichen Verwendung geprüft werden. Das Plugin gibt keine Zusicherung über Rechts- oder Steuerkonformität.

## Noch nicht umgesetzt

Die aktuelle Version enthält unter anderem **keine** vollständige Umsetzung folgender Funktionen:

- strukturierte E-Rechnung wie XRechnung oder ZUGFeRD
- QR-Codes für SEPA- oder PayPal-Zahlungen
- automatische Erkennung und Übernahme von E-Rechnungsdaten
- zusätzlicher Konto-/Kontenrahmen-Import
- automatische GWG-Klassifikation
- Sonderabschreibungen oder feste automatische AfA-Listen
- geführte Ersteinrichtung
- wiederkehrende Buchungsvorlagen
- USt-VA-Arbeitsbericht
- Anlagenverzeichnis
- strukturierter CSV-, XML- oder JSON-Import und -Export
- steuerjahr- und versionsabhängige Berichtsmappings
- automatischer Abgleich oder eine abschließende Korrekturprüfung durch Steuerfachpersonen

Weitere Vorschläge und offene fachliche Fragen sind in [requirements.md](requirements.md) dokumentiert. Die dortige Zielvision ist kein pauschaler Umsetzungsauftrag.

## Entwicklung und Tests

Die vorhandenen PHPUnit-Tests liegen im Verzeichnis [`tests/`](tests/), die Konfiguration in [`tests/phpunit.xml.dist`](tests/phpunit.xml.dist).

Die zentrale Projektdokumentation und die verbindlichen Anforderungen befinden sich in [requirements.md](requirements.md).

## Mitwirkende und Entstehung

Das Projekt kombiniert klassische WordPress-/WooCommerce-Entwicklung mit KI-gestützter Implementierung. Fachliche Entscheidungen, Tests und Freigaben müssen weiterhin nachvollziehbar dokumentiert und von den jeweiligen Verantwortlichen geprüft werden.
