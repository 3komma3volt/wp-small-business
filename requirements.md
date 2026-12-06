# Wp-small-business – Anforderungen und Projektdokumentation

> **Zweck:** Arbeitsgrundlage für Entwicklung und KI-Programmieragenten. Anforderungen beschreiben Zielumfang; sie sind nicht automatisch sämtlich für die aktuelle Version freigegeben.
> **Produktkontext laut Auftrag:** WordPress-/WooCommerce-Plugin „Wp-small-business“, Theme Flatsome, selbst gehostete Installation. Konkrete Versionsstände und Laufzeitdetails sind in der Ausgangsdokumentation nicht festgehalten (siehe TODOs).

## 1. Projektüberblick und Umfang

Das Plugin ist eine primär im WordPress-Backend genutzte Buchhaltungsanwendung mit WooCommerce-Anbindung und Unterstützung einer EÜR. Gesamtvision: Verkäufe und Ausgangsrechnungen, Eingangsbelege/Ausgaben, Kontierung und Abschreibung, Storno/Korrekturen, Journal sowie EÜR-Datenaufbereitung und PDF-Export.

Die Entwicklung erfolgt schrittweise. **V1-Startumfang** ist ein Plugin-Grundgerüst mit ersten Backend-Menüpunkten. Noch nicht genutzte Bereiche dürfen eine „Implemented Later“-Seite zeigen. Nur ausdrücklich beauftragte/freigegebene Teilumfänge umsetzen; die Zielvision ist kein pauschaler Umsetzungsauftrag.

### Verbindliche Agentenregeln

- Nur explizit beauftragte Funktionen implementieren; keine eigenständige Umsetzung des Gesamtumfangs.
- Bei mehrdeutigen, widersprüchlichen oder phasenübergreifenden Aufträgen vor Umsetzung nachfragen.
- Kleine notwendige Ergänzungen zunächst als Vorschlag benennen, nicht ungefragt umsetzen.
- Risiken, Konflikte, Annahmen und offene Punkte explizit ausweisen.
- `requirements.md` bei genehmigten Anforderungsänderungen aktualisieren: bestehende ID pflegen oder neue eindeutige ID vergeben, Status anpassen, offene Fragen als geklärt markieren und Changelog-Eintrag ergänzen.
- Keine unbelegten Aussagen zu rechtlicher oder steuerlicher Konformität. Fachliche/rechtliche Prüfpunkte bleiben ausdrücklich solche.

## 2. Umgebung und technische Fakten

| Bereich | Dokumentierter Stand |
|---|---|
| CMS / Shop | WordPress mit WooCommerce |
| Theme / Hosting | Flatsome; selbst gehostet (Angaben aus dem Projektauftrag, nicht in der bisherigen Requirements-Datei spezifiziert) |
| Anwendung | WordPress-Backend; keine separate Frontend-App erforderlich (FR-001) |
| PDF | Dompdf-/PDF-Pipeline wird verwendet; Einbindung ohne feste Abhängigkeit auf ein bestimmtes Fremdplugin (FR-015, FR-007) |
| Uploads | Eingangsbelege außerhalb der normalen Mediathek in einem geschützten Upload-Unterordner; Downloads über geschützte Admin-Routen (NFR-005, OPEN-011) |

<!-- TODO/FRAGE: WordPress-, WooCommerce-, PHP- und Dompdf-Versionen, Mindestversionen, Hosting-/Dateisystemannahmen sowie unterstützte Browser/Umgebungen angeben. -->
<!-- TODO/FRAGE: Die vorliegende Dokumentation nennt Flatsome, aber keine besonderen Theme-Integrationen oder Abhängigkeiten; bestätigen, ob für das Plugin relevant. -->

## 3. Architektur, Navigation und Konventionen

### 3.1 Admin-Navigation

- Plugin-Name „WP Small Business“ öffnet standardmäßig den ersten Menüpunkt „Journal“.
- Es gibt eine eigene, sinnvoll gegliederte Backend-Navigation. „EÜR-Export“ ist als eigener Menüpunkt verfügbar.
- Veraltete Platzhalter „Übersicht“ und „Kontierung & Abschreibung“ werden nicht angezeigt.
- Zentraler Bereich „Einstellungen“ mit Tabs: „Firma“, „PDF-Rechnung“, „Nummernkreise“, „Kontenverwaltung“ und „Ausgangsrechnungen“.
- „PDF-Rechnung“ enthält die Tabs „Einstellungen“ und „Templates“; Rechnungsnummernkreis wurde in „Nummernkreise“ verschoben. „Kontenverwaltung“ behält „Übersicht“ und „Einstellungen“.
- Firma: Firmenname/-anschrift sowie Bankdaten. PDF-Rechnung: keine Bearbeitung von Firmenname/-anschrift.
- Die Seite „Ausgangsrechnungen“ enthält nur noch die Übersicht; die Navigation ohne weitere Tabs entfällt. Die bisherigen Ausgangsrechnungs-Einstellungen liegen im gleichnamigen Tab der zentralen Einstellungsseite.
- Eingangsbelege: Tabs „Übersicht“ und „Ausgabe erfassen“.
- Kontenverwaltung: Tabs „Übersicht“ und „Einstellungen“.
- Nicht implementierte, aber vorhandene Menüpunkte dürfen gemäß V1-Umfang eine „Implemented Later“-Seite anzeigen (OPEN-001).

### 3.2 Bekannte Dateistruktur

Die bisher dokumentierte Aufteilung der Admin-Klasse:

- `includes/class-wp-small-business-admin.php` – zentrale Admin-Klasse, Hook-Registrierung, gemeinsame Einstellungen/Services sowie Nummernvergabe- und PDF-Kernlogik; bindet spezialisierte Traits ein.
- `includes/admin/trait-wp-small-business-admin-sales-overview.php` – Seite „Ausgangsrechnungen“: Pagination/Tabellen-Rendering, Statusmeldungen, chronologische Batch-Vergabe fehlender Rechnungsnummern.
- `includes/admin/trait-wp-small-business-admin-sales-settings-page.php` – Ausgangsrechnungs-Einstellungen im gleichnamigen Tab der zentralen Einstellungsseite.
- `includes/admin/trait-wp-small-business-admin-invoice-settings-page.php` – Seite „PDF-Rechnungen“ (Einstellungen, Templates, Nummernkreis laut damaligem Stand): Formulare, Felder und Hinweis-/Fehlerausgaben im Settings-Kontext.

Die Aufteilung sollte bestehende Logik wartbarer strukturieren, nicht selbst funktional erweitern. Die Navigation wurde später geändert: Nummernkreise sind nun ein übergeordneter Einstellungs-Tab. Dateiliste und damalige Tab-Beschreibung sind daher nicht zwingend vollständig aktuell.

<!-- TODO/FRAGE: Aktuelle Verzeichnis-/Dateistruktur, Plugin-Hauptdatei, weitere Klassen/Traits und tatsächliche Zuständigkeiten gegen Repository abgleichen; die obige Liste ist nur der dokumentierte Architekturstand. -->

### 3.3 Entwicklungs-/Sicherheitskonventionen

- Änderungen an Einstellungen und Daten müssen serverseitig validiert werden. Für zustandsändernde Admin-Aktionen: POST statt reinem GET, Nonce- und Capability-Prüfung, kontextgerechtes Sanitizing/Escaping und WordPress-typische Rückmeldung (PRG, wo spezifiziert).
- Dateien/Belege sind geschützt bereitzustellen; nicht direkt öffentlich verlinken.
- Persistenz, Nummernvergabe, Storno und Zuordnungen müssen nachvollziehbar und migrationsfähig bleiben.
- Nummern/Belege dürfen nicht durch Bearbeitung oder Löschung stillschweigend neu vergeben/umgeschrieben werden, soweit die jeweilige Fachregel dies ausschließt.

## 4. Funktionale Anforderungen

Status „Bestätigt (beauftragt)“ bedeutet freigegebener Teilumfang, nicht automatisch Aussage zum Implementierungsstand. „Vorschlag“ und „nicht vorgesehen“ sind kein Implementierungsauftrag. IDs bleiben als Referenzen stabil.

### 4.1 Basisumfang und Ausgangsrechnungen

| ID | Status | Anforderung und Prüfhinweis |
|---|---|---|
| FR-001 | Bestätigt | Primär WordPress-Backend; Funktionen sind im WP-Admin nutzbar, keine separate Frontend-App erforderlich. |
| FR-002 | Bestätigt | Admin-Navigation gemäß Abschnitt 3.1. Klick auf Plugin-Namen öffnet Journal; EÜR-Datenaufbereitung und PDF-Download über „EÜR-Export“. |
| FR-003 | Bestätigt | WooCommerce-Verkäufe für Buchhaltungszwecke berücksichtigen und zur buchhalterischen Verarbeitung referenzieren können. |
| FR-004 | Bestätigt | Ausgangsrechnungen aus WooCommerce-Verkäufen erzeugen und der EÜR zuordnen; Zuordnung Rechnung ↔ Verkauf ↔ EÜR muss nachvollziehbar sein. |
| FR-005 | Bestätigt | Rechnungs-PDF nach Kauf an Kunden versenden können; Versandoption und Versandereignis müssen protokollierbar sein. |
| FR-006 | Bestätigt / beauftragt | Eingangsrechnungen/Ausgaben im Backend verwalten: Tabs „Übersicht“ und „Ausgabe erfassen“, paginierte Liste sowie Anlegen/Bearbeiten. Felder: Belegdatum, aktives Buchungskonto, optionales Vorsteuer-/USt-Konto, externe Lieferantenbeleg-ID, Beschreibung, Betrag, USt-Darstellung, Zahlungsstatus; Zahlungsdatum wird am Eingangsbeleg separat erfasst. Belegnummer dauerhaft `EB-000001`-Format; Vergabe aus eigener Counter-Tabelle transaktional mit Sperre, beim Bearbeiten unverändert und nie wiederverwendet. Optionaler Upload PDF/JPG/PNG/WebP bis 10 MB. Speicherung außerhalb der Mediathek im privaten Upload-Unterordner; Bereitstellung nur über nonce- und capabilitygeschützte Admin-Routen. Berechtigte Benutzer können gespeicherte Belege als ZIP laden. Die ursprüngliche FR-006-Umsetzung legte allgemeine Beleg-/Kontierungsdaten an; Abschreibungslogik war damals ausdrücklich ausgenommen. Spätere, gesonderte Erweiterungen FR-023–026 sind maßgeblich für Aufteilung/Abschreibung und nicht rückwirkend Teil des ursprünglichen Auftrags. Prüfhinweise: paginierte Liste; Aufteilungen und vollständig als Abschreibung erfasste, nicht aufgeteilte Belege sichtbar kennzeichnen. |
| FR-007 | Bestätigt / beauftragt | EÜR-Daten für benutzerdefinierten Zeitraum als PDF exportieren; geschützter Download nur für gültigen Zeitraum, vorhandene Dompdf-/PDF-Pipeline, keine neue Fremdabhängigkeit. Inhalt und Berechnungs-/Zeitraumregeln siehe Abschnitt 4.7 und offene Punkte. |
| FR-008 | Bestätigt | Nach Ende eines Testmodus Rechnungen nicht einfach löschen, sondern über Storno-Prozess korrigieren. Löschpfad einschränken; Storno-Prozess vorhanden/definiert. |
| FR-009 | Bestätigt / beauftragt | Anpassbare Rechnungsvorlagen über geeignetes Template-System. Erste Umsetzung dateibasierte Templates im Plugin-/Upload-Ordner, Template-Tab mit Bearbeitung/Neuerstellung und Live-Vorschau. Technologie nicht festgelegt; „Jinja“ war nur Beispiel. |
| FR-010 | Bestätigt / beauftragt | Rechnungslogo und konfigurierbare Kopf-/Fußbereiche. Erste Umsetzung über Einstellungsseite inkl. Medienauswahl/Upload und Logogröße; UI/Template-Konzept kann später erweitert werden. Rechnungstitel und Stornobeleg-Titel separat konfigurierbar. |
| FR-014 | Bestätigt | Produktivbetrieb: Stornierung darf keine Lücken im Rechnungsnummernkreis durch Entfernen erzeugen; nachvollziehbare Korrekturbelege statt Löschung/Nummernsprung. |
| FR-015 | Bestätigt / beauftragt | Wiederverwendbarer PDF-Export, zunächst für Rechnungsvorschau auf Einstellungsseite. Geschützter Backend-Export-Endpoint; Schaltfläche „Vorschau-PDF exportieren“. Vorschau skaliert proportional zum verfügbaren Fenster-/Spaltenraum bis zu realistischer A4-Maximalbreite, nicht gestaucht und ohne unnötigen horizontalen Scrollbalken. Dompdf über lokal/verfügbare Autoloader, ohne Bindung an Fremdplugin. |
| FR-016 | Bestätigt / beauftragt | „Verkäufe & Ausgangsrechnungen“ zeigt paginierte WooCommerce-Bestellungen mit Datum, Bestellnummer und Betrag; Standard 20 pro Seite, per Variable/Filter anpassbar. Als Basis späterer Buchhaltungsfunktionen kennzeichnen. |
| FR-017 | Bestätigt / beauftragt | Sicherheitsabfrage vor Papierkorb/Endgültig-löschen auf WooCommerce-Bestellseiten: Einzel- und Mehrfachaktion inkl. HPOS-Ansicht. Bestätigung erforderlich; Abbrechen stoppt zuverlässig. |
| FR-018 | Bestätigt / beauftragt | Die Verkäufe-Seite „Ausgangsrechnungen“ zeigt nur die Übersicht inklusive Bestellstatus; eine Tab-Navigation entfällt. Die bisherigen Einstellungen liegen im Tab „Ausgangsrechnungen“ der zentralen Einstellungsseite und speichern eine konfigurierbare Checkbox-Liste der für Bilanzierung berücksichtigten WooCommerce-Status. Die alte URL mit `tab=settings` wird dorthin weitergeleitet. Bestellungen mit nicht ausgewähltem Status bleiben sichtbar, Betrag wird durchgestrichen und mit `*` versehen; Erläuterung unter der Tabelle. Ein Statuswechsel zu `wc-cancelled` setzt den Betrag nicht eigenständig auf 0 €; Korrekturen werden über nachvollziehbare WooCommerce-Refunds gebucht. Einnahmen-Standardkonto aus aktiven Konten vom Typ „Einnahmen“ auswählen und als Plugin-Einstellung speichern; manuelle Kontenzuordnung je Bestellung möglich, sonst Standard verwenden; Zuordnung pro Bestellung speichern. Rechnung, Journal und EÜR nutzen denselben Einnahmenkonto-Resolver. Bei Rechnungserstellung wirksames Standardkonto als Bestellmetadatum speichern. Bestehende Rechnungen ohne/mit ungültiger Konto-Metadaten verwenden validierten Standardkonto-Fallback; gültige manuelle Zuordnungen bleiben erhalten. |
| FR-019 | Bestätigt / beauftragt | Beim Speichern der Einstellungen in „PDF-Rechnung“ und im übergeordneten Tab „Nummernkreise“ WordPress-typisches grünes, ausblendbares Notice-Banner „Einstellungen gespeichert.“ oberhalb des Inhalts anzeigen (erfolgreiches Speichern über `options.php`). |
| FR-020 | Bestätigt / beauftragt | Straße und Hausnummer in Rechnungsadresse als Einheit ohne Trennumbruch. Falls WooCommerce Hausnummer in `billing_address_2` liefert, vor Ausgabe mit `billing_address_1` zusammenführen; gilt in allen Rechnungstemplates und PDF/Vorschau. |
| FR-021 | Bestätigt / beauftragt | Unter dem Template-Inhalt kleine Tabelle der wichtigsten Platzhalter: `{{invoice_number}}`, `{{date}}`, `{{customer_name}}`, `{{grand_total}}`, `{{#items}}...{{/items}}`, `{{{company_lines_html}}}`, `{{{header_text_html}}}`, `{{{footer_text_html}}}`. Weitere Platzhalter siehe FR-007/Umgebungseinstellungen. |
| FR-022 | Bestätigt / beauftragt | Kontenverwaltung mit Tabs „Übersicht“/„Einstellungen“. Übersicht zeigt ausschließlich aktive Konten, paginiert: Nummer, Bezeichnung, Typ, optional verknüpfte Steuerkonten und Steuersätze; fehlende Verknüpfung verständlich anzeigen, vorhandene Nummer und Bezeichnung. Einstellungen erlauben berechtigten Benutzern Konto anlegen, bearbeiten, aktivieren/deaktivieren/löschen. Servervalidierung, Nonce/Capability, sichere POST-Verarbeitung, kontextgerechtes Escaping/Sanitization und WordPress-typische PRG-Rückmeldung. Keine Zustandsänderung nur per GET. Referenzregeln: Löschen/Deaktivieren bei Referenzen blockieren und referenzierende Konten nennen; keine Selbstreferenz, keine fehlende/inaktive Steuerkontoreferenz. Steuerprozentsatz nur erforderlich, wenn Steuerkonto gewählt ist; 0 % ist gültig. |
| FR-023 | Bestätigt / beauftragt | Eingangsbeleg ist zentraler Originalrechnungs-Datensatz mit unveränderlicher interner `EB-...`-Nummer. Aufteilungs-/Abschreibungsdaten ergänzen den Beleg und ändern Nummernkreis/Originalnummer nicht. |
| FR-024 | Bestätigt / beauftragt | Eingangsbeleg in mehrere buchhalterische Anteile aufteilen (z. B. Sofortaufwand und AfA-Anteile). Netto und Steuer getrennt gegen die jeweiligen Originalbelegwerte abgleichen; Cent-Rest dem letzten Anteil. Aufgeteilten Beleg nicht zusätzlich als ungeteilten Gesamtbetrag auswerten. |
| FR-025 | Bestätigt / beauftragt | Jeder Abschreibungsfall verweist auf Quellbeleg und genau einen Aufteilungsanteil, erhält keine eigene Eingangsbelegnummer. Originalbeleg, Anteil und `EB-...` bleiben nachvollziehbar. |
| FR-026 | Bestätigt / beauftragt | Je Abschreibungsfall Nutzungsdauer und Beginn erfassen. Manuell festgelegter abschreibungsfähiger Anschaffungs-/Herstellungskosten-Anteil linear über Nutzungsmonate verteilen; Restcent in letzten Monat. Backend-Übersicht je Fall mit Quellbeleg, Konto, Basisbetrag, Dauer, Zeitraum und aufklappbarem Monatsplan. Keine feste AfA-Liste/automatische Ermittlung des abzuschreibenden Betrags; keine Sonderabschreibungen. Automatische Vorbelegung und Quelldatum des Beginns offen. EÜR-Aufbereitung/PDF verwenden bestätigte Monatsplanbeträge und Zeitraumregel ohne Neuberechnung. |
| FR-027 | Bestätigt / beauftragt | Eingangsbeleg im Bearbeitungsmodus über roten Storno-Button am Formularende stornieren; Bestätigung, anschließend in Übersicht behalten. Storno getrennt vom Zahlungsstatus; noncegeschütztes persistentes Stornomerkmal, sichtbar; gegen erneutes Speichern in UI und Datenhaltung sperren. Kein „Neueingabe“-Button. Ausschluss stornierter Beträge aus Bilanzierung wird später umgesetzt. |
| FR-030 | Bestätigt / beauftragt | Read-only Journal: Verkäufe, Rückerstattungen, Eingangsbelege/Ausgaben und monatliche Abschreibungszeilen chronologisch mit Suche/Filtern, Summen und Drill-down. Filter Zeitraum/Konto/Art/Status konsistent; Summen exakt über vollständiges Filterergebnis, unabhängig von Pagination. Stornierte/anders markierte Datensätze bleiben sichtbar und per Status filterbar. Granularität und Datumslogik in Abschnitt 4.6. Journal ändert keine Quellbuchungen, Belege, Nummernkreise oder EÜR. |
| FR-034 | Bestätigt / beauftragt | Optional generiertes Rechnungs-PDF an WooCommerce-Mail `customer_processing_order` anhängen; standardmäßig aus. Checkbox unter „Aktive Vorlage“. Nur bei aktivierter Option und echter `WC_Order` lesbares PDF anhängen; fehlt die gespeicherte Datei, wird sie vor dem Versand einmal mit unveränderter Nummer und unverändertem Rechnungsdatum am vorhandenen Pfad neu erzeugt. Erneuter Versand behält Nummer und gespeichertes PDF stabil. Bei PDF-Fehler Mail ohne Anhang versenden und WooCommerce-Logger sowie `error_log()` verwenden. `customer_on_hold_order` vorerst nicht berücksichtigen. |
| FR-035 | Bestätigt / beauftragt | HPOS-kompatible Metabox „PDF-Rechnung“ in WooCommerce-Bestellbearbeitung. Screen-ID `wc_get_page_screen_id( 'shop-order' )`, ausschließlich `WC_Order`-Methoden und bestehende Rechnungsmetadaten. Bei vorhandenen Rechnungsmetadaten bleiben Nummer, Erstellungsdatum und Download-Link sichtbar, auch wenn die PDF-Datei fehlt; der Download-Link erzeugt sie einmal am gespeicherten Pfad mit derselben Nummer und demselben Rechnungsdatum neu. Erst ohne Rechnungsmetadaten wird „PDF-Rechnung erstellen“ angezeigt. Erstellen-Link ohne verschachteltes Formular. Erstellen/Download prüfen Nonce und `edit_shop_orders`; PDF bleibt durch Verzeichnisschutz/Admin-Handler vor Direktzugriff geschützt. Konkrete Fehler in Bestellansicht ausgeben und per `error_log()` protokollieren. |
| FR-036 | Bestätigt / beauftragt | WooCommerce-Refunds erhalten eigene lückenlose Stornonummern, unabhängig vom Rechnungszähler; Standard `ST{YYYY}-{SEQ}`, Pflege als Tab „Nummernkreise“. Bestehende Refunds idempotent und batchweise nachnummerieren; fehlende Nummern optional lazy vergeben. Refund-Hook speichert `_wsb_credit_note_number` und zusätzliche Zähler-Metadaten ausschließlich über `WC_Order_Refund`; jede Teilrückerstattung eigene Nummer. Vergabe atomar mit DB-Lock in chronologischer Reihenfolge. Formatwechsel ändern vorhandene Nummern nicht. Journal-Belegnummer/Buchungstext referenziert Storno- bzw. Ursprungsrechnungsnummer. Alte PDF-Tab-URL auf „Nummernkreise“ weiterleiten. |
| FR-037 | Bestätigt / beauftragt | Für jede Erstattung genau ein unveränderlicher Stornobeleg-PDF mit Stornonummer; Voll-/Teilrefund getrennt, Statusänderung allein erzeugt keinen Beleg. Refund-/Lazy-Download rendert bestehende Rechnungsvorlage mit Titel „Storno“, Erstattungsdatum, Ursprungsrechnung, negativen Refund-Positionen, Steuern und Grund; Refund-ID ist keine Belegnummer. Admin-Metabox und Journal bieten geschützten Download; Kunden-/Gastzugriff via Bestellbesitz bzw. Order-Key. Optionaler, standardmäßig deaktivierter `customer_refunded_order`-Anhang. Bei überschrittener Summe oder fehlender Datei keine Neuberechnung. Gelöschte Refund-Nummern bleiben via Tombstone gesperrt und im Journal als gelöscht erkennbar. Warnung „ohne Erstattung“ nur bei Status „Storniert/Erstattet“, nicht „In Wartestellung“. |

### 4.2 Konten- und Firmeneinstellungen

- **Persistente Konten (DATA-006):** eigene Datenhaltung mit stabiler interner Konto-ID, eindeutiger Kontonummer, Aktiv-Status und referenziellen Steuerkonto-Verknüpfungen. Versionierte, idempotente Migration/Seeding von Standardkonten bei Neuinstallation/Migration: fehlende Standardkonten ergänzen, bestehende/bearbeitete Benutzerdatensätze nicht überschreiben; wiederholbar ohne Duplikate/Datenverlust.
- **Firma:** bearbeitbare Felder Firmenname und Firmenanschrift aus bisherigen PDF-Einstellungen; zusätzlich Kontoinhaber, Bankname, IBAN, BIC, Kontonummer und Bankleitzahl/Sort Code. Schaltfläche importiert erstes gültiges Konto aus WooCommerce `woocommerce_bacs_accounts` in Formularfelder, ohne unmittelbar zu speichern. Bei fehlenden Daten verständliche Rückmeldung; bestehende Firmendaten bei Felderweiterung erhalten.
- Das IBAN-Feld in „Firma“ zeigt nach clientseitiger Format-/Prüfsummenprüfung einen übersetzbaren Hinweis. Leere, kleingeschriebene oder mit Leerzeichen formatierte Eingaben beeinflussen das Speichern nicht; es gibt bewusst keine neue serverseitige Validierung oder Formularsperre.
- PDF-Templates unterstützen `{{bank_account_name}}`, `{{bank_name}}`, `{{iban}}`, `{{bic}}`, `{{account_number}}`, `{{sort_code}}`. Platzhaltererklärung im Template-Editor ein-/ausklappbar.
- **Abschreibungen:** Einstellungs-Tab enthält konfigurierbare GWG-Netto-Grenze, Standard `800,00 €`. Diese Einstellung implementiert für sich keine automatische GWG-Klassifikation, Abschreibungslogik oder Zuordnung. Die separat beauftragte AfA liest sie nicht als automatische Klassifikationsregel; jeder Fall wird bewusst mit individuellen Daten angelegt.
- Bereits gespeicherte Firmendaten bleiben erhalten und werden weiter in Rechnungs-PDFs und EÜR-PDF-Auswertungen genutzt.

### 4.3 Belege, Aufteilungen und Abschreibung

- DATA-007: Aufteilungsanteile und Abschreibungsfälle sind Kinddaten eines bestehenden Eingangsbelegs; keine eigene Eingangsbelegnummer. Rückwärtskompatibel; bestehende nicht aufgeteilte Belege funktionieren weiter. Jeder Abschreibungsfall referenziert eindeutig Beleg und Anteil.
- Aufteilungsanteile führen getrennte Netto-/Steuerbeträge. Jede Anteil-Kontierung braucht ein aktives Buchungskonto; Vorsteuer-/USt-Konten optional und wie beim bestehenden Beleg validiert. Abschreibungsfelder nur bei Anteilen vom Typ „Abschreibungsfall“ anzeigen. Zusätzliche Anteile ab dritter Zeile vor Speichern entfernbar. Option „Gesamten Beleg als Abschreibungsfall erfassen“ als eigener Listenpunkt; Detailfelder nur bei Aktivierung. Übersicht kennzeichnet Anteilzahl und nicht aufgeteilte, vollständig als Abschreibung erfasste Belege.
- Netto- und Steueraufteilung getrennt gegen entsprechende berechnete Originalwerte prüfen. Bei Aufteilung/Monatsverteilung Cent-Rest jeweils dem letzten Anteil/Monat zuweisen.
- Nach erstmaligem Speichern einer Aufteilung sind Belegsumme, Gesamtbeleg-Kontierung, Anteile und AfA-Fälle dieses Belegs nicht mehr änder-/löschbar. Erlaubte Metadaten-/Dateipflege darf Nummer oder historische Zuordnung nicht ändern.
- Neuanlagen basieren auf Eingangsrechnungen; Bestandsanlagen werden in aktueller Version ignoriert. Nutzungsdauer je Fall, keine feste AfA-Liste, kein automatisches Ermitteln des abzuschreibenden Anteils, keine Sonderabschreibungen.

### 4.4 Rechnungs-PDF, Templates und Versand

- Rechnungsvorschau und Export verwenden gleiche PDF-/Dompdf-Pipeline; Vorschau wird als echtes PDF gerendert, damit Seitenumbrüche und Fußzeilenposition übereinstimmen. A4-Proportionen/Responsive-Verhalten gemäß FR-015.
- Das unter „Nummernkreise“ gepflegte Datumsformat für `{DATE}` gilt zugleich für `{{date}}` in Rechnungs- und Stornobeleg-Vorschauen/PDFs. Leere oder nicht gesetzte Werte verwenden den dokumentierten Nummernkreis-Default.
- Konfigurierbarer Kopftext erscheint im Rechnungs-Header, Fußtext als feste Fußzeile am Seitenende jeder Seite (auch mehrseitig); nicht im Inhaltsbereich.
- WooCommerce-Versandkosten sind bei Betrag > 0 separate Rechnungsposition; Rechnungssumme bleibt WooCommerce-Bestellsumme. Live-JavaScript-Renderer und PDF-Renderer haben gleiche Versand-Platzhalter. Template-Editor dokumentiert `{{shipping_label}}` und `{{shipping_total}}` samt bedingter Section.
- Fehlt Rechnungslogo in Template-Vorschau, ein Beispiel-Platzhalterbild anzeigen.
- Rechnungsadresse: Straße und Hausnummer untrennbar, ggf. `billing_address_2` vor Ausgabe mit `billing_address_1` zusammenführen (FR-020).
- Platzhalterübersicht enthält mindestens die in FR-021 aufgezählten Werte; zusätzliche Firmen-/Bank-/Versandplatzhalter siehe Abschnitte 4.2/4.4.

### 4.5 EÜR-Datenaufbereitung und PDF-Export

- Read-only Backend-Vorschau für frei wählbaren Zeitraum; konsolidiert nach den Einstellungen berücksichtigte WooCommerce-Verkäufe, Refunds, Eingangsbelege/Ausgaben und Kontenzuordnungen.
- Verkäufe nach Status-Einstellungen in berücksichtigt/nicht berücksichtigt trennen. Umsatz wird nur anhand verifiziertem WooCommerce-Zahlungsdatum (`date_paid`) erfasst. Unbezahlte, fehlgeschlagene oder nicht eindeutig bezahlte Verkäufe sind keine Einnahmen und werden als Datenlücke markiert. Teil-/Vollrefunds separat nach Refund-Datum abziehen; Zahlung und Erstattung nicht doppelt zählen. Ein bloßer Statuswechsel zu `wc-cancelled` verändert den Betrag nicht.
- Eingangsbelege zunächst nach Belegdatum berücksichtigen, unabhängig davon, ob bezahlt; spätere Zahlungs-/Cashflow-Regel offen. Beleg besitzt eigenes Zahlungsdatum; fehlende Bestandsdaten im Export als „Nicht erfasst“ kennzeichnen.
- Netto, Steuer/Vorsteuer und Brutto separat zeigen, soweit Quelldaten zuverlässige Trennung erlauben; Summen nach Einnahmen-/Ausgabenkonto.
- Nicht aufgeteilter Eingangsbeleg einmal berücksichtigen. Bei Aufteilung nur Sofortaufwand-Anteile je Anteils-Kontierung, kein voller Gesamtbeleg. AfA-Fälle separat als Betriebsausgabe/AfA: ausschließlich gespeicherte Monatsplanbeträge, deren Abschreibungsmonat den gewählten Zeitraum berührt; angebrochene Monate vollständig, nicht anteilig. Keine AfA-Neuberechnung; keine doppelte Erfassung als Sofortaufwand oder Gesamtbeleg. Restcent-Regel des vorhandenen Plans bleibt erhalten.
- Vorschau und PDF verwenden identische gefilterte AfA-Summe sowie dieselben Fall-/Monatsdetails aus Quelle, Konto und Monatsplan.
- Geschützter PDF-Download für gültigen Zeitraum über vorhandene Dompdf-/PDF-Pipeline. PDF kennzeichnet die Ausgabe als interne/vorbereitende Auswertung, nicht als amtliche Anlage EÜR oder steuerlich geprüfte Zuordnung.
- PDF weist AfA-Monatssumme separat als Betriebsausgabe aus und zeigt je Fall Quellbeleg, Konto und berücksichtigte Monatsbeträge.
- PDF enthält vollständige Vorgangslisten für Verkäufe, Refunds und Eingangsbelege/Ausgaben mit Zahlungs-/Refund-Datum, Beleg-/Rechnungsnummer, Beschreibung, Konto, Netto-, Steuer-, Bruttobetrag und USt-/Vorsteuersatz.
- Amtliche EÜR-Zeilenzuordnungen, eigene AfA-Berechnung im PDF, Sonderabschreibungen und Steuerberatung sind außerhalb dieses Auftrags.

<!-- TODO/FRAGE: Der frühere Abschnitt zur EÜR sagt „Eingangsbelege nach Belegdatum“ und berücksichtigt bezahlte wie unbezahlte Belege; der spätere PDF-Auftrag verlangt bei Verkäufen verifiziertes Zahlungsdatum und separate Refund-Daten. Für Ausgaben bleiben Zahlungs-/Belegdatum und Cashflow-Abgrenzung fachlich zu bestätigen; keine Regel über den dokumentierten Stand hinaus ableiten. -->

### 4.6 Journal

Read-only; keine Veränderung an Quellbuchungen, Belegen, Nummernkreisen oder bestehenden EÜR-Auswertungen. Filter/Suche nach Zeitraum, Konto, Art und Status; Drill-down zu Belegen/Details. Sichtbare Stornos/markierte Datensätze bleiben filterbar.

| Journaltyp | Zeilengranularität | Datumslogik |
|---|---|---|
| Verkauf | Eine WooCommerce-Bestellung | Rechnungs-Ausstellungsdatum, Fallback Bestelldatum |
| Rückerstattung | Eine negative Korrekturzeile je Refund | Erstattungs-/Erstellungsdatum des Refunds |
| Nicht aufgeteilter Eingangsbeleg | Eine Zeile | Belegdatum |
| Aufgeteilter Eingangsbeleg | Eine Zeile je Sofortaufwand-Anteil, ohne Gesamtbetrag | Belegdatum |
| Abschreibung | Ausschließlich monatliche AfA-Zeilen; Anteilbetrag nicht zusätzlich führen | Datum des jeweiligen Monatsplans |

Summen Netto/Steuer/Brutto umfassen exakt alle gefilterten sichtbaren Zeilen und werden über das vollständige Filterergebnis, nicht nur aktuelle Pagination, berechnet. Journal-AfA zeigt Monatsplanzeilen. EÜR verwendet dieselben gespeicherten Monatsplanbeträge gemäß eigener Zeitraumregel, unabhängig von Journal-Filtern/Pagination.

**Umsetzungshinweis Zahlungseingänge:** Für WooCommerce-Verkäufe gilt ein positives, aus `WC_Order::get_date_paid()` gelesenes `date_paid` als verifiziertes Zahlungsdatum. Fehlt es, bleibt der Journalverkauf mit unveränderter Nummer und Rechnungs-/Bestelldatumslogik als „Unbezahlt“ sichtbar; in der EÜR wird er als Datenlücke statt als Einnahme ausgewiesen. Die Standard-WooCommerce-Integration bildet Teilzahlungen weder betragsmäßig noch als gesonderten Zahlungsstatus eindeutig ab. Deshalb werden hierfür in dieser Umsetzung keine zusätzlichen Betrags-, Status- oder EÜR-Regeln eingeführt; eine solche Erweiterung erfordert vorab eine bestätigte fachliche Anforderung.

### 4.7 Refunds / Stornobelege

FR-036/037: Refund-Nummer und PDF sind vom Rechnungsnummernkreis getrennt; je Refund eigene Nummer/PDF, Teilrefunds separat. Nummernvergabe chronologisch, atomar, vorhandene Nummern bei Formatwechsel nicht verändern; Tombstone erhält gelöschte Nummern. PDF unveränderlich und auf Refund gespeichert; weder Bestellstatus allein noch erneuter Versand darf neue Belege/Nummern erzeugen. Bei Refund-Summe über dem zulässigen Betrag oder fehlender Datei kein neuer PDF-Stand berechnen. Zugriffsregeln, Metadaten und Mail-Hooks siehe FR-036/037 im Abschnitt 4.1.

## 5. Datenmodell, Datenbank und Migrationen

Keine finale Tabellenstruktur ohne gesonderten Auftrag festlegen (DATA-005). Datenmodell muss schrittweise Phasenerweiterungen ohne inkonsistente Datenbrüche unterstützen (DATA-001); Integrität und Audit-Trail vorsehen, damit Änderungen/Zuordnungen historisch nachvollziehbar sind (DATA-003); Migrationen für spätere Phasen mitdenken (DATA-004). Voraussichtliche Objekte: Verkäufe, Ausgangsrechnungen, Eingangsbelege/Ausgaben, Kontierungen, Nummernkreise, Stornos (DATA-002).

| ID | Festlegung |
|---|---|
| DATA-006 | Eigene persistente Kontenhaltung, interne stabile ID, eindeutige Kontonummer, Aktivstatus, Steuerkonto-Referenzen; versionierte, idempotente Standardkonto-Migration ohne Überschreiben von Benutzerdaten. |
| DATA-007 | Aufteilungsanteile/AfA-Fälle als Kinddaten des Eingangsbelegs; Rückwärtskompatibilität; keine neue `EB-...`-Nummer; eindeutige Referenz Fall → Beleg und Anteil. |
| DATA-008 | Vorschlag: steuerliche Berichtsmappings (z. B. EÜR/USt) je Steuerjahr versionieren, damit neue Zuordnungen alte Jahre nicht stillschweigend ändern. |
| Zähler | FR-006 nennt eigene Counter-Tabelle und transaktionale Sperre für `EB-...`; bestehender Rechnungszählerstatus heißt `wp_small_business_invoice_counter_state`. Refund-Zähler/Metadaten siehe FR-036. Keine weiteren finalen Tabellen-/Spaltennamen dokumentiert. |
| Anhänge | Belege außerhalb Mediathek, geschützter Upload-Unterordner, geschützte Downloads; Retention/Aufbewahrung fachlich offen. Rechnungs-PDF ebenfalls gegen Direktzugriff schützen (FR-035). |

<!-- TODO/FRAGE: Früh festzulegende DB-Entscheidungen / Tabellen- und Migrationsstrategie klären (OPEN-012); finales Schema ausdrücklich nicht aus dieser Requirements-Datei ableiten. -->

## 6. Bekannte Hooks, APIs, Metadaten und Dateinamen

Nur in den Anforderungen ausdrücklich benannte Schnittstellen/Bezeichner; keine Vollständigkeitsbehauptung:

- WooCommerce-Mail-Hooks: `customer_processing_order` (Rechnungsanhang, optional); `customer_refunded_order` (Stornobeleganhang, optional und standardmäßig deaktiviert). `customer_on_hold_order` wird vorerst nicht berücksichtigt.
- WooCommerce-Daten/API: echte `WC_Order`-Instanz; Refund-Verarbeitung/-Metadaten ausschließlich über `WC_Order_Refund`; HPOS-Screen über `wc_get_page_screen_id( 'shop-order' )`; Capability `edit_shop_orders`.
- Refund-Metadatum: `_wsb_credit_note_number`; zusätzliche Zähler-Metadaten vorgesehen, Namen nicht festgelegt.
- WooCommerce-Firmendaten-Quelle: `woocommerce_bacs_accounts` (erstes gültiges Konto in Formularfelder importieren, nicht sofort speichern).
- WooCommerce-Rechnungs-/EÜR-Daten: `date_paid`; Bestellstatus `wc-cancelled`; Bestell-Key für Gastzugriff.
- PDF: Dompdf, vorhandene lokale/verfügbare Autoloader; `options.php` für spezifizierte Einstellungs-Notices.
- Eingangsbelege: Nummer `EB-000001` (Schema `EB-...`); Stornonummernstandard `ST{YYYY}-{SEQ}`; Rechnungszählerstatus `wp_small_business_invoice_counter_state`.
- Template-Platzhalter: siehe FR-021 und Abschnitte 4.2/4.4; HTML-Varianten `{{{company_lines_html}}}`, `{{{header_text_html}}}`, `{{{footer_text_html}}}`.

<!-- TODO/FRAGE: Repository-Prüfung nötig, um tatsächliche registrierte Hooks, vollständige Meta-Key-Namen, DB-Tabellen, Endpoints, Capabilities und Filter/API-Verträge zu dokumentieren. -->

## 7. Nicht beauftragte / spätere Erweiterungen

Diese Punkte erweitern den Umsetzungsumfang nicht automatisch:

| ID | Status | Inhalt / Grenze |
|---|---|---|
| FR-011 | Vorschlag (später) | QR-Codes für SEPA- oder PayPal-Zahlungen auf Rechnungen. |
| FR-012 | Vorschlag (später) | Erkennung maschinenlesbarer E-Rechnungsdaten aus hochgeladenen PDFs mit Feldvorbefüllung; nur bei zuverlässiger Erkennung und mit Benutzerprüfung. |
| FR-013 | Vorschlag, teilweise konkretisiert | Kontierung/Kontenrahmen und Abschreibungsvarianten (z. B. GWG). Beauftragte Basisfälle zu Aufteilungen/AfA sind FR-023–026; weitere Kontenrahmen-/AfA-Varianten bleiben Vorschlag. |
| FR-028 | Vorschlag (später) | Geführte Ersteinrichtung für Unternehmensprofil, Geschäftsjahr, grundlegende Steuer-/USt-Einstellungen und Startkonten; Mindestparameter vor erster Buchung, Startsetup ohne DB-Handarbeit. |
| FR-029 | Vorschlag (später) | Wiederkehrende Buchungsvorlagen, ggf. aus Buchungen abgeleitet; mindestens Konto, Steuerbehandlung, Betrag, Beschreibung. Änderung der Vorlage verändert keine vorhandenen Buchungen. |
| FR-031 | Nicht vorgesehen | Separater USt-VA-Arbeitsbericht für Bemessungsgrundlagen/Steuerbeträge nach Zeitraum und Mapping; bis Änderungsauftrag nicht umsetzen/priorisieren. OPEN-024: auch Zuordnungsfelder und Prüfregeln derzeit nicht festlegen. |
| FR-032 | Vorschlag (später) | Anlagenverzeichnis mit Anlagenstamm, Verlauf und periodischen Auswertungen; Quellbeleg-Verknüpfung, reproduzierbar je Geschäftsjahr, als Arbeitsdokument exportierbar. Verbindliche Ausweislogik offen (OPEN-025). |
| FR-033 | Vorschlag (später) | Strukturierter Import/Export mindestens CSV, optional XML/JSON; Feldzuordnung, Vorschau, Fehlerprotokoll, protokollierte Läufe, Dublettenhinweise, maschinenlesbare nachvollziehbare Versionierung. |
| DATA-008 | Vorschlag (später) | Berichtsmappings je Steuerjahr versionieren; keine stille Rückwirkung auf alte Jahre. |

## 8. Annahmen, offene Fragen und Prüfpunkte

### 8.1 Annahmen / geklärte Sachstände

| ID | Status | Sachstand |
|---|---|---|
| OPEN-001 | Geklärt (V1) | V1 startet mit Plugin-Grundgerüst und ersten Admin-Menüs; ungenutzte Menüs dürfen „Implemented Later“ zeigen. Erweiterung nur per Auftrag. |
| OPEN-002 | Geklärt (Voraussetzung) | Funktionierende und konfigurierte WordPress-Installation erforderlich. |
| OPEN-003 | Annahme | Fachentscheidungen zu E-Rechnung, Kontierung und Abschreibung nicht final; Freigabe vor Implementierung. |
| OPEN-004 | Geklärt / Verweis | Redundanter Verweis auf OPEN-001; hier aus ID-/Historiengründen erhalten. |
| OPEN-011 | Geklärt / umgesetzt laut Dokumentation | Geschützter Upload-Unterordner, keine Mediathek, capability-/noncegeschützte Admin-Downloads. ZIP umfasst alle gespeicherten Eingangsbelege mit interner `EB-...`-Nummer im Dateinamen. Bei fehlender/unlesbarer Datei kein unvollständiges Archiv; ursprüngliche Spezifikation nennt auch Abbruch bei leerem Belegbestand oder fehlender ZIP-Unterstützung mit verständlichem Hinweis. Retention/Aufbewahrung bleibt OPEN-013. |
| OPEN-018 | Geklärt | Netto- und Steueranteile getrennt gegen entsprechende berechnete Originalbelegwerte abgleichen. |
| OPEN-019 | Geklärt | Jeder Anteil benötigt aktives Buchungskonto; Vorsteuer-/USt-Konto optional und nach bisheriger Belegvalidierung. |
| OPEN-020 | Geklärt | Restcent bei Betrags-/Monatsverteilung dem letzten Anteil/Monat zuweisen. |
| OPEN-021 | Geklärt | Nach erster Speicherung der Aufteilung sind Summe, Gesamt-Kontierung, Anteile und AfA-Fälle unveränderlich/unlöschbar; zulässige Metadaten-/Dateipflege ändert weder Nummer noch Historie. |
| OPEN-022 | Geklärt / beauftragt | In EÜR-Auswertung Sofortaufwand-Anteile einmalig nach Belegdatum/Kontierung. AfA separat und ausschließlich gespeicherte Monatsplanbeträge, deren Abschreibungsmonat Zeitraum berührt; angebrochene Monate voll, kein Anteil. Nie zusätzlich Sofortaufwand oder voller Originalbeleg. |
| OPEN-023 | Geklärt (Scope) | FR-023–026 separat beauftragt; nicht rückwirkender Bestandteil früherer Aufträge. |
| OPEN-024 | Nicht vorgesehen / ignorieren | USt-VA-Arbeitsbericht-Felder und Prüfregeln derzeit nicht entscheiden oder umsetzen. |

### 8.2 Offene fachliche/technische Fragen

| ID | Status | Frage / geklärter Teil |
|---|---|---|
| OPEN-005 | Teilweise offen | Festgelegt: produktives Storno erzeugt keine Nummernlücken; Nummernkreisformat ist konfigurierbar mit Datums-/Sequenz-Platzhaltern und Beispielvorschau. Offen: Präfix-Policies, Jahreswechsel, Wiederanlaufregeln. |
| OPEN-006 | Teilweise offen | Recherchebasis zu E-Rechnung vorhanden (Abschnitt 8.3). Projektentscheidung ausstehend: Formate/Profile (z. B. XRechnung/ZUGFeRD), Validierungsregeln und Benutzeranzeige „PDF + XML“. |
| OPEN-007 | Teilweise geklärt | Aktuell Kontenverwaltung mit gelieferten Standardkonten und enthaltenen Kontotypen. Offen: weitere Kontenrahmen/Typ-Sets und Auswahl-/Mappingkonzept. |
| OPEN-008 | Teilweise geklärt | GWG-Grenze konfigurierbar, Standard `800,00 € netto`; Nutzungsdauer pro Fall, keine fixe AfA-Liste; Bestandsanlagen ignoriert, Neuanlagen aus Eingangsrechnungen; keine eigene `EB-...`-Nummer; keine Sonder-AfA; Basisanteil manuell linear verteilt. Offen bleibt automatische Vorbelegung des AfA-Beginns einschließlich Quelldatum. |
| OPEN-009 | Offen | Wann endet der Testmodus und welche Bedingungen steuern den Wechsel in den Produktivmodus? |
| OPEN-010 | Offen | Welche Berechnungsregeln und Inhalte muss der EÜR-PDF-Export konkret enthalten? Der beauftragte Stand in FR-007/Abschnitt 4.5 ergänzt Umfang, ersetzt aber keine fachliche Freigabe. |
| OPEN-012 | Offen | Welche DB-Entscheidungen früh festlegen, um spätere Migrationen zu minimieren? |
| OPEN-017 | Offen | Fachlich klären, ob Storno-/Korrekturbelege und Sonderfälle (z. B. Teilrefunds) für Bilanzierungsrelevanz gesonderte Regeln benötigen. Keine Aussage zur Steuerkonformität. |
| OPEN-025 | Offen | Verbindliche fachliche Regeln und Ausweislogik für Anlagenverzeichnis je Steuerjahr? |
| — | Offen / zu bestätigen | Zeitraum- und Zahlungslogik der Eingangsbelege: Vorbereitung berücksichtigt bezahlte und unbezahlte nach Belegdatum; PDF-Spezifikation erfasst Zahlungsdatum und markiert fehlende Werte als „Nicht erfasst“. Cashflow-Regel bleibt ausdrücklich offen. |
| — | Offen / zu bestätigen | Versionen, Plugin-Dateistruktur und genaue Hooks/APIs/DB-Objekte sind nicht vollständig aus dieser Requirements-Datei ableitbar. |

### 8.3 Fachliche/rechtliche Prüfpunkte vor Implementierung/Freigabe

| ID | Prüfpunkt |
|---|---|
| OPEN-013 | Anforderungen zu Aufbewahrung, Nachvollziehbarkeit und Stornierung rechtsverbindlich klären. |
| OPEN-014 | Keine ungeprüfte Rechts-/Steuerkonformitätsbehauptung; Freigaben dokumentieren. |
| OPEN-015 | Verlässlichkeit/Nachvollziehbarkeit der Erkennung und Übernahme von E-Rechnungsdaten evaluieren und dokumentieren. |
| OPEN-016 | Fachliche Validität der EÜR-Berechnungsregeln vor Export-Implementierung freigeben. |

### 8.4 Recherchebasis zu OPEN-006 (nicht rechtsverbindlich)

- [UStG § 14 – Ausstellung von Rechnungen](https://www.gesetze-im-internet.de/ustg_1980/__14.html): Recherchebasis der Ausgangsdokumentation zu strukturiertem elektronischem Format, Pflichtangaben und maschineller Verarbeitung.
- [UStG § 27 Abs. 38 – Übergangsregelungen](https://www.gesetze-im-internet.de/ustg_1980/__27.html): gestaffelte Übergangsregeln.
- [BMF-FAQ zur obligatorischen E-Rechnung](https://www.bundesfinanzministerium.de/Content/DE/FAQ/e-rechnung.html): laut Ausgangsdokumentation Orientierung zur B2B-E-Rechnung ab 2025; FAQ selbst nicht bindend.

Aus dieser Recherche folgen ohne weiteren Auftrag keine finalen Rechtsaussagen. Vor produktiver Umsetzung fachlich/rechtlich prüfen.

## 9. Entwicklungs- und Testhinweis

`reset-tests.php` im WordPress-Root ist ein Entwicklungs-/Testhilfsskript. Es setzt den Rechnungszählerstatus `wp_small_business_invoice_counter_state` zurück und entfernt zugeordnete Rechnungsnummern-/PDF-Metadaten an WooCommerce-Bestellungen. Keine reguläre Produktivfunktion; bei bereits ausgestellten Rechnungen auf Produktivsystemen nicht einsetzen.

## 10. Changelog und Dokumentationspflege

Bei genehmigten Änderungen: Datum, betroffene ID(s), Änderung/Auswirkung und Freigabestatus ergänzen. Bestehende Einträge nicht löschen, wenn sie für Scope, Migration oder Historie nötig sind. Nachfolgende Einträge nach diesem Muster anfügen:

```text
### YYYY-MM-DD — [IDs]
- Änderung:
- Status/Auftrag:
- Betroffene Bereiche / offene Punkte:
```

### Übernommene Dokumentationshistorie der Ausgangsdatei

- **Ausgangsstand, Abschnitte 1–6:** Zweck, Umfangsgrenze, Anforderungen/Status, Annahmen und offene Fragen, E-Rechnungsrecherche, Änderungsregel und `reset-tests.php`-Hinweis.
- **Nachtrag Abschnitte 7–8:** Admin-Klasse in zentrale Klasse und spezialisierte Traits aufgeteilt; FR-018 samt Status-, Bilanzierungs-, Einnahmenkonto- und Resolver-Regeln ergänzt.
- **Nachtrag Abschnitte 9–10:** FR-022/DATA-006 Kontenverwaltung und Persistenz; FR-006 Verwaltung von Eingangsbelegen, `EB-...`-Zähler, Upload/ZIP-Schutz und Abgrenzung der späteren AfA-Erweiterung ergänzt.
- **Nachtrag Abschnitt 11:** EÜR-Datenaufbereitung inkl. Status, Beleg-/Zahlungslogik, Konten, Aufteilung und gespeicherter AfA-Monatspläne beauftragt.
- **Nachträge Abschnitte 12–14:** FR-007 PDF-Ausgabe, Versand-/Erstattungs-/Rechnungsdarstellung, Firma/Bankdaten und Template-Platzhalter, Navigationsneuordnung sowie konfigurierbare GWG-Grenze ergänzt.
- **Nachtrag Abschnitt 15:** Funktionsabgleich: FR-028/029/032/033, DATA-008 und OPEN-025 als spätere Vorschläge; FR-030 separat beauftragt; FR-031/OPEN-024 nicht vorgesehen. Keine bestätigten Anforderungen entfernt.
- **Nachtrag Abschnitt 16:** FR-030 Journal mit Read-only-Grenze, Granularität, Datumslogik, Pagination-unabhängigen Summen und AfA-Regeln ergänzt.

### 2026-12-05 — [FR-007, FR-036, FR-037]
- Änderung: EÜR-Vorschau und EÜR-PDF verwenden für Erstattungen ausschließlich die gespeicherte Stornobelegnummer aus `_wsb_credit_note_number`; die WooCommerce-Refund-ID bleibt internes Feld. Fehlende Stornobelegnummern werden leer ausgegeben und als Datenlücke gemeldet.
- Status/Auftrag: Beauftragt und umgesetzt; die Nummernvergabe selbst bleibt unverändert.
- Betroffene Bereiche / offene Punkte: Keine neue Vergabelogik oder Änderung bestehender Nummern. Die bestehende Datenlücken-Warnung in Vorschau und PDF wird verwendet.

### 2026-12-05 — [FR-034, FR-035]
- Änderung: Ausgestellte Rechnungs-PDFs werden bei Übersicht- und Metabox-Downloads unverändert aus dem geschützten Speicher gestreamt. Ein gespeicherter, aber fehlender/unlesbarer Pfad wird als Fehler geloggt und nicht neu erzeugt.
- Status/Auftrag: Beauftragt und umgesetzt; Stornobeleg-Downloads behalten bereits dasselbe Unveränderlichkeitsverhalten. EÜR-PDFs sind weiterhin je Exportzeitpunkt neu berechnete Vorbereitungsberichte und keine gespeicherten ausgestellten Belege.
- Betroffene Bereiche / offene Punkte: Erzeugung bleibt nur für Bestellungen ohne gespeicherten PDF-Pfad zulässig. Keine Änderung an Rechnungsnummern oder Stornonummern.

### 2026-12-05 — [FR-020, FR-037]
- Änderung: Rechnungen und Stornobelege verwenden dieselbe gemeinsame Aufbereitung der WooCommerce-Bestelladresse. Eine allein in `billing_address_2` gespeicherte Hausnummer wird mit der Straße verbunden; sonstige Zusätze bleiben eigene Zeilen und leere Felder erzeugen keine Leerzeile.
- Status/Auftrag: Beauftragt und umgesetzt; das bestehende Rechnungsformat bleibt unverändert.
- Betroffene Bereiche / offene Punkte: Weitere Dokumenttypen mit separatem Kundenadressaufbau wurden nicht gefunden; EÜR verwendet keine Kundenadresse.

### 2026-12-05 — [FR-018, FR-037]
- Änderung: Die Einstellung „Stornierte Rechnungen als Null (0 €) bilanzieren“ wurde entfernt. `wc-cancelled` verändert Buchungsbeträge nicht mehr ohne Refund; nachvollziehbare Korrekturen erfolgen ausschließlich über WooCommerce-Erstattungen.
- Status/Auftrag: Nach fachlicher Prüfung beauftragt und umgesetzt.
- Betroffene Bereiche / offene Punkte: Die Statusauswahl für bilanzierte Verkäufe bleibt unverändert. Bestehende gespeicherte Altwerte der entfernten Option werden nicht mehr ausgewertet.

### 2026-12-06 — [FR-015, FR-036, FR-037]
- Änderung: Das in „Nummernkreise“ gespeicherte Datumsformat für `{DATE}` steuert zusätzlich `{{date}}` in Rechnungsvorschau, Rechnungs-PDF und Stornobeleg-PDF; das globale WordPress-Datumsformat wird dafür nicht mehr unabhängig verwendet.
- Status/Auftrag: Nach Ursachenanalyse ausdrücklich beauftragt und umgesetzt; auch die Beschreibung im Einstellungsfeld wurde entsprechend präzisiert.
- Betroffene Bereiche / offene Punkte: Bereits ausgestellte und gespeicherte PDFs bleiben unverändert und werden nicht rückwirkend neu gerendert. Neue Vorschauen und erst anschließend erzeugte PDFs verwenden das Plugin-Datumsformat.

### 2026-12-06 — [FR-010]
- Änderung: Auf der Einstellungsseite „Firma“ wird neben dem IBAN-Feld eine clientseitige Format- und Prüfsummenprüfung mit lokalisierbaren Grün-/Rot-Hinweisen ausgeführt.
- Status/Auftrag: Beauftragt und umgesetzt; das Speichern wird nicht blockiert und es wurde keine serverseitige IBAN-Prüfung ergänzt.
- Betroffene Bereiche / offene Punkte: Prüfung beim Laden, bei `blur` und `change`; Leerfeld bleibt neutral, Leerzeichen und Kleinbuchstaben werden toleriert. Es werden keine gespeicherten Daten verändert.

### 2026-12-06 — [FR-034, FR-035]
- Änderung: Fehlende oder nicht lesbare Rechnungs-PDFs werden bei Download und aktivem E-Mail-Anhang einmal pro Request aus den vorhandenen Rechnungsdaten neu erzeugt. Vorhandene Rechnungsnummer, Rechnungsdatum und gespeicherter relativer Pfad bleiben unverändert; nur vollständig nummernlose Rechnungen verwenden die bisherige neue Nummernvergabe.
- Status/Auftrag: Beauftragt und umgesetzt. Die Metabox behält bei vorhandenen Rechnungsmetadaten den Download-Button; dessen Klick regeneriert und liefert die Datei aus.
- Betroffene Bereiche / offene Punkte: Erzeugungsfehler zeigen einen konkreten Ursachenhinweis und werden per `error_log()` sowie, soweit verfügbar, über den WooCommerce-Logger protokolliert. Direkte Dateizugriffe und bestehende Nonce-/Capability-Prüfungen bleiben unverändert.

### 2026-12-06 — [FR-015, FR-020, FR-034, FR-035]
- Änderung: Die Rechnungsvorschau in den PDF-Einstellungen verwendet ausschließlich die jüngste geeignete ausgestellte Rechnung. Als Aktualitätskriterium gilt der gespeicherte Rechnungs-Erstellzeitpunkt `_wp_small_business_invoice_issued_at` absteigend; bei Altbestand ohne Zeitstempel dient das Bestellerstellungsdatum, bei Gleichstand die Bestell-ID. Bestellung und aktuelle Rechnungsadresse werden über die WooCommerce-Order-API frisch geladen und gemeinsam gemäß FR-020 aufbereitet.
- Status/Auftrag: Nach Ursachenanalyse ausdrücklich beauftragt und umgesetzt.
- Betroffene Bereiche / offene Punkte: Geeignet sind Bestellungen mit persistierter Rechnungsnummer und mindestens einer Rechnungsposition. Vorschau und Vorschau-Export erzeugen oder verändern gespeicherte Rechnungs-PDFs nicht; bereits ausgestellte Dateien bleiben unverändert.

---

## Anhang A. ID-Register

Dieses Register dient dem schnellen Auffinden; normative Details stehen in den Abschnitten 4–8.

- **Funktional:** FR-001–010, FR-014–030, FR-034–037 (FR-011–013 und FR-028/029/031–033 unter späteren Vorschlägen; FR-031 nicht vorgesehen). IDs FR-017–027 sind oben zusammengeführt, nicht umnummeriert.
- **Nicht-funktional:** NFR-001–005. NFR-001: phasenweise Entwicklung, nur freigegebene Umfänge. NFR-002: eindeutige, versionierbare, agentenauswertbare Dokumentation. NFR-003: keine unbelegten Rechts-/Steuerkonformitätsaussagen. NFR-004: Datenübernahmen nachvollziehbar und durch Benutzer prüf-/bestätigbar. NFR-005: Belege möglichst nicht öffentlich und möglichst nicht in normaler Mediathek.
- **Daten:** DATA-001–008 (DATA-008 Vorschlag); Details Abschnitt 5.
- **Offen/Prüfung:** OPEN-001–025, mit ausgelassenen Nummern entsprechend Ausgangsdokumentation; Status/Details Abschnitt 8.
