# Requirements: WordPress Buchhaltungs-Plugin (WooCommerce + EÜR)

## 1) Zweck und Geltungsbereich

Dieses Dokument beschreibt die Anforderungen für ein WordPress-Plugin zur Buchhaltung mit WooCommerce-Anbindung und Unterstützung einer Einnahmenüberschussrechnung (EÜR).  
Es dient als gemeinsame Grundlage für Entwickler und AI-Agenten.

**Wichtige Abgrenzung:** Der unten beschriebene Gesamtumfang ist die Zielvision. Er ist **nicht** automatisch der Umsetzungsumfang der ersten Version.

---

## 2) Umsetzungsprinzipien (verbindlich für Entwicklungsaufträge)

- Nur explizit beauftragte Funktionen implementieren.
- Keine eigenständige Umsetzung des kompletten Gesamtumfangs ohne Auftrag.
- Bei mehrdeutigem oder phasenübergreifendem Auftrag vor Umsetzung Rückfrage stellen.
- Kleine notwendige Ergänzungen nur als Vorschlag markieren, nicht ungefragt umsetzen.
- `requirements.md` bei Anforderungsänderungen aktualisieren, wenn beauftragt oder genehmigt.
- Risiken, Konflikte und offene Punkte explizit benennen.

---

## 3) Anforderungsstatus und Klassifikation

### 3.1 Bestätigte Anforderungen (funktional)

| ID | Typ | Beschreibung | Akzeptanz-/Prüfhinweis |
|---|---|---|---|
| FR-001 | Bestätigt | Das Plugin ist primär als WordPress-Backend-Anwendung vorgesehen. | Funktionen sind im WP-Admin nutzbar; keine separate Frontend-App erforderlich. |
| FR-002 | Bestätigt | Es gibt eine eigene Backend-Seite mit sinnvoll gegliederten Untermenüs für Bedienung und Einrichtung. | Navigationsstruktur im WP-Admin vorhanden und nutzbar. |
| FR-003 | Bestätigt | WooCommerce-Verkäufe sollen für Buchhaltungszwecke berücksichtigt werden. | Verkäufe können für buchhalterische Verarbeitung referenziert werden. |
| FR-004 | Bestätigt | Aus WooCommerce-Verkäufen sollen Ausgangsrechnungen erzeugt und der EÜR zugeordnet werden können. | Zuordnung Rechnung ↔ Verkauf ↔ EÜR ist nachvollziehbar. |
| FR-005 | Bestätigt | Rechnungs-PDFs sollen nach Kauf an Kunden versendet werden können. | Versandoption verfügbar; Versandereignis protokollierbar. |
| FR-006 | Bestätigt | Eingangsrechnungen/Ausgaben sollen manuell erfasst werden können, inklusive Beleg-Upload. | Erfassung und Upload im Backend durchführbar. |
| FR-007 | Bestätigt | EÜR-Daten sollen für benutzerdefinierte Zeiträume als PDF exportierbar sein. | Zeitraum auswählbar; Export erzeugt PDF. |
| FR-008 | Bestätigt | Nach Ende eines Testmodus sollen Rechnungen nicht einfach gelöscht, sondern über Storno-Prozess korrigiert werden. | Löschpfad eingeschränkt; Storno-Prozess vorhanden/definiert. |
| FR-014 | Bestätigt | Im Produktivbetrieb dürfen durch die Stornierungsfunktion keine Lücken im Rechnungsnummernkreis entstehen. | Storno erzeugt nachvollziehbare Korrekturbelege statt Löschung/Nummernsprünge durch Entfernen. |
| FR-015 | Bestätigt (beauftragt) | Eine wiederverwendbare PDF-Exportfunktion wird bereitgestellt und zunächst aus der Einstellungsseite für den Export der Rechnungsvorschau verwendet. Die Rechnungsvorschau passt ihre A4-Seitengröße proportional an die verfügbare Fenster- und Spaltenbreite an und nutzt die verfügbare Breite bis zur realistischen A4-Maximalbreite. Die Dompdf-Einbindung erfolgt ohne feste Abhängigkeit auf ein bestimmtes Fremdplugin. | Export-Endpoint im Backend vorhanden; Einstellungsseite bietet „Vorschau-PDF exportieren“; Vorschau behält das A4-Seitenverhältnis, wirkt nicht gestaucht und erzeugt bei ausreichender Breite keinen unnötigen horizontalen Scrollbalken; Dompdf wird über lokale bzw. verfügbare Autoloader aufgelöst. |
| FR-016 | Bestätigt (beauftragt) | Im Bereich „Verkäufe & Ausgangsrechnungen“ gibt es eine erste Übersicht mit paginierter Liste von WooCommerce-Bestellungen (standardmäßig 20 pro Seite, per Variable anpassbar), inklusive Datum, Bestellnummer und Betrag. | Übersicht im WP-Admin zeigt Bestellungen mit Pagination; Seitengröße ist standardmäßig 20 und über Variable/Filter anpassbar; Bereich ist als Basis für spätere Buchhaltungsfunktionen gekennzeichnet. |
| FR-017 | Bestätigt (beauftragt) | Auf WooCommerce-Bestellseiten im Backend wird vor „In den Papierkorb“ bzw. „Endgültig löschen“ eine Sicherheitsabfrage angezeigt (Einzelaktion und Mehrfachaktion, inkl. HPOS-Ansicht). | Lösch-/Papierkorb-Aktion wird erst nach Bestätigung ausgeführt; Abbrechen stoppt die Aktion zuverlässig. |
| FR-019 | Bestätigt (beauftragt) | Beim Speichern der Einstellungen im Bereich „PDF-Rechnungen“ (Tabs „Einstellungen“ und „Rechnungsnummernkreis“) wird eine WordPress-typische Erfolgsmeldung „Einstellungen gespeichert.“ als Banner oberhalb des Inhalts angezeigt. | Nach erfolgreichem Speichern über options.php erscheint auf den genannten Tabs ein grünes, ausblendbares Admin-Notice-Banner. |
| FR-020 | Bestätigt (beauftragt) | In Rechnungsadressen bleiben Straße und Hausnummer als zusammengehörige Einheit in Vorschau und PDF erhalten (kein Trennumbruch zwischen Straßenname und Hausnummer). | In allen Rechnungs-Templates wird zwischen Straße und Hausnummer ein nicht umbrechender Abstand genutzt, sodass kein Zeilenumbruch nur vor der Hausnummer entsteht; wenn WooCommerce Hausnummer in `billing_address_2` liefert, wird sie vor der Ausgabe mit `billing_address_1` zusammengeführt. |
| FR-021 | Bestätigt (beauftragt) | Im Bereich „PDF-Rechnungen“ wird im Template-Editor eine kleine Tabelle mit der Erklärung der wichtigsten Template-Platzhalter angezeigt. | Tabelle ist unterhalb des Template-Inhalts sichtbar und erläutert mindestens: `{{invoice_number}}`, `{{date}}`, `{{customer_name}}`, `{{grand_total}}`, `{{#items}}...{{/items}}`, `{{{company_lines_html}}}`, `{{{header_text_html}}}`, `{{{footer_text_html}}}`. |
| FR-022 | Bestätigt (beauftragt) | Im Bereich „Kontenverwaltung“ gibt es Tabs „Übersicht“ und „Einstellungen“. Die Übersicht zeigt nur aktive Konten mit Kontonummer, Bezeichnung, Typ, optionalen Steuerkonto-Verknüpfungen und Steuerprozentsätzen. Die Einstellungen erlauben für berechtigte Benutzer das Anlegen, Bearbeiten, Aktivieren/Deaktivieren und Löschen von Konten mit serverseitiger Validierung, Nonce-/Capability-Prüfung und WordPress-typischen Rückmeldungen (Post/Redirect/Get). | Tabelle ist paginiert nutzbar und zeigt bei fehlenden Verknüpfungen einen verständlichen Platzhalter; verknüpfte Konten werden mit Nummer und Bezeichnung angezeigt. Zustandsänderungen erfolgen nicht per reinem GET. Pflicht-/Referenzprüfungen laufen serverseitig (inkl. gültiger 0-%-Werte). Löschen/Deaktivieren wird blockiert, wenn Referenzen bestehen; referenzierende Konten werden benannt. |

### 3.2 Nicht-funktionale Anforderungen

| ID | Typ | Beschreibung | Akzeptanz-/Prüfhinweis |
|---|---|---|---|
| NFR-001 | Bestätigt | Schrittweise Entwicklung in Phasen; nicht alle Ziel-Funktionen in Version 1. | Umsetzung ist auf explizit freigegebene Teilumfänge begrenzt. |
| NFR-002 | Bestätigt | Anforderungen müssen eindeutig, versionierbar und für Agenten auswertbar dokumentiert sein. | IDs vorhanden; offene Punkte/Annahmen klar getrennt. |
| NFR-003 | Bestätigt | Keine unbelegten Aussagen zu rechtlicher/steuerlicher Konformität. | Dokument enthält Prüfpunkte statt Konformitätsbehauptungen. |
| NFR-004 | Bestätigt | Nachvollziehbarkeit von Datenübernahmen (z. B. aus Belegen) ist sicherzustellen. | Benutzer kann erkannte Daten prüfen/bestätigen. |
| NFR-005 | Bestätigt | Hochgeladene Belege sollen möglichst nicht öffentlich zugänglich sein und nach Möglichkeit nicht in der normalen WP-Mediathek erscheinen. | Technische Umsetzung wird auf Zugriffsschutz und Speicherort geprüft. |

### 3.3 Daten- und Erweiterbarkeitsanforderungen

| ID | Typ | Beschreibung | Akzeptanz-/Prüfhinweis |
|---|---|---|---|
| DATA-001 | Bestätigt | Datenmodell muss schrittweise Erweiterung über mehrere Entwicklungsphasen unterstützen. | Neue Funktionen können ohne inkonsistente Datenbrüche ergänzt werden. |
| DATA-002 | Bestätigt | Voraussichtliche Datenobjekte: Verkäufe, Ausgangsrechnungen, Eingangsbelege/Ausgaben, Kontierungen, Nummernkreise, Stornos. | Objekte sind in der Spezifikation berücksichtigt, ohne finale Tabellenfestlegung. |
| DATA-003 | Bestätigt | Anforderungen an Integrität und Nachvollziehbarkeit (Audit-Trail) sind vorzusehen. | Änderungen/Zuordnungen sind historisch nachvollziehbar. |
| DATA-004 | Bestätigt | Migrationsanforderungen für spätere Funktionsphasen müssen mitgedacht werden. | Erweiterungen können per Migration eingeführt werden. |
| DATA-005 | Bestätigt | Konkretes finales DB-Schema wird ohne gesonderten Auftrag nicht festgelegt. | Dokument beschreibt Bedarf und offene DB-Entscheidungen statt finaler Struktur. |
| DATA-006 | Bestätigt (beauftragt) | Für die Kontenverwaltung wird eine eigene persistente Datenhaltung mit stabiler interner Konto-ID, eindeutiger Kontonummer, Aktiv-Status sowie referenziellen Steuerkonto-Verknüpfungen verwendet. Standardkonten werden bei Neuinstallation bzw. Migration idempotent eingespielt, ohne benutzergeänderte Datensätze zu überschreiben. | Migration ist versioniert und mehrfach ausführbar ohne Duplikate oder Datenverlust; fehlende Standardkonten werden ergänzt, bestehende Benutzerdaten bleiben erhalten. |

### 3.4 Vorschläge / mögliche spätere Erweiterungen (nicht für V1 vorausgesetzt)

| ID | Typ | Beschreibung | Hinweis |
|---|---|---|---|
| FR-009 | Bestätigt (beauftragt) | Anpassbare Rechnungsvorlagen über ein geeignetes Template-System. | Erste Umsetzung enthält dateibasierte Templates im Plugin/Upload-Ordner, Template-Tab mit Bearbeitung und Neuerstellung sowie Live-Vorschau; Technologie offen, „Jinja“ bleibt nur Beispiel. |
| FR-010 | Bestätigt (beauftragt) | Rechnungen unterstützen Logo sowie konfigurierbare Kopf-/Fußbereiche. | Erste Umsetzung über Einstellungsseite inkl. Medienauswahl/Upload und Logogröße; UI/Template-Konzept wird später erweitert. |
| FR-011 | Vorschlag (später) | QR-Codes für SEPA- oder PayPal-Zahlungen auf Rechnungen. | Als Erweiterungsoption geplant. |
| FR-012 | Vorschlag (später) | Erkennung maschinenlesbarer E-Rechnungsdaten in hochgeladenen PDFs mit Feldvorbefüllung. | Nur bei zuverlässiger Erkennung; Benutzerprüfung erforderlich. |
| FR-013 | Vorschlag (später) | Unterstützung von Kontierung/Kontenrahmen-Auswahl und Abschreibungsfällen (z. B. GWG). | Fachlogik vor Implementierung zu spezifizieren. |

### 3.5 Annahmen

| ID | Typ | Beschreibung | Validierung |
|---|---|---|---|
| OPEN-001 | Geklärt (V1) | Version 1 startet mit einem Grundgerüst des WordPress-Plugins inklusive erster Backend-Menüpunkte. Noch nicht genutzte Menüpunkte dürfen eine „Implemented Later“-Seite anzeigen. | Gilt als aktueller V1-Startumfang; Erweiterungen nur per Auftrag. |
| OPEN-002 | Geklärt (Voraussetzung) | Das Plugin setzt eine funktionierende und konfigurierte WordPress-Installation voraus. | Technische Vorbedingung für Installation und Betrieb. |
| OPEN-003 | Annahme | Für E-Rechnung, Kontierung und Abschreibung sind fachliche Entscheidungen noch nicht final. | Vor Implementierung fachliche Freigabe erforderlich. |

### 3.6 Offene Fragen

| ID | Typ | Frage / Klärungsbedarf | 
|---|---|---|
| OPEN-004 | Geklärt (Verweis) | Siehe OPEN-001 (aktueller V1-Startumfang). |
| OPEN-005 | Teilweise offen | Festgelegt: Durch Stornierung dürfen im Produktivbetrieb keine Lücken entstehen. Es gibt nun ein Konfigurations-Tab für Nummernkreisformat mit Datums-/Sequenz-Platzhaltern und Beispielvorschau. Offen bleiben fachliche Regeln zu Präfix-Policies, Jahreswechsel und Wiederanlaufregeln. |
| OPEN-006 | Teilweise offen (Recherchebasis vorhanden) | Recherchebasis: E-Rechnung im B2B-Kontext erfordert ein strukturiertes elektronisches Format, das elektronische Verarbeitung ermöglicht (UStG §14). Übergangsregelungen bestehen (UStG §27 Abs. 38). Offen bleibt die projektspezifische Entscheidung zu unterstützten Formaten/Profilen (z. B. XRechnung/ZUGFeRD), zu Validierungsregeln und zur Darstellung „PDF + XML“ für Benutzer. |
| OPEN-007 | Teilweise geklärt | Aktuell ist eine Kontenverwaltung mit gelieferten Standardkonten und den darin enthaltenen Kontotypen umgesetzt. Offen bleibt die spätere fachliche Entscheidung, ob zusätzliche Kontenrahmen/Typ-Sets unterstützt werden sollen und wie deren Auswahl/Mapping erfolgen muss. |
| OPEN-008 | Offen | Welche fachlichen Regeln und Eingabedaten gelten für GWG/Abschreibungen? |
| OPEN-009 | Offen | Wann endet der Testmodus, und welche Bedingungen steuern den Übergang in den produktiven Modus? |
| OPEN-010 | Offen | Welche Berechnungsregeln/Inhalte muss der EÜR-PDF-Export konkret enthalten? |
| OPEN-011 | Offen | Welche konkrete Speicherstrategie für Belege wird bevorzugt (Sicherheits-/Zugriffsmodell, Trennung von Medienbibliothek)? |
| OPEN-012 | Offen | Welche DB-Entscheidungen sollen früh festgelegt werden, um spätere Migrationen zu minimieren? |

### 3.7 Fachliche und rechtliche Prüfpunkte (vor Implementierung/Freigabe)

| ID | Typ | Prüfpunkt |
|---|---|---|
| OPEN-013 | Fachlicher Prüfpunkt | Rechtliche Anforderungen zu Aufbewahrung, Nachvollziehbarkeit und Stornierung verbindlich klären. |
| OPEN-014 | Fachlicher Prüfpunkt | Keine ungeprüfte Aussage zur Rechts- oder Steuerkonformität treffen; Freigaben dokumentieren. |
| OPEN-015 | Fachlicher Prüfpunkt | Verlässlichkeit und Nachvollziehbarkeit der E-Rechnungsdaten-Erkennung/Übernahme evaluieren und dokumentieren. |
| OPEN-016 | Fachlicher Prüfpunkt | Inhaltliche/fachliche Validität von EÜR-Berechnungsregeln vor Export-Implementierung freigeben. |

---

## 3.8 Recherchebasis zu OPEN-006 (nicht rechtsverbindlich)

- [UStG §14 – Ausstellung von Rechnungen](https://www.gesetze-im-internet.de/ustg_1980/__14.html): Definition der E‑Rechnung als strukturiertes elektronisches Format, Pflichtangaben, Anforderungen an Verarbeitung.
- [UStG §27 Abs. 38 – Übergangsregelungen](https://www.gesetze-im-internet.de/ustg_1980/__27.html): zeitlich gestaffelte Übergänge für zulässige Rechnungsformen.
- [BMF FAQ zur obligatorischen E‑Rechnung](https://www.bundesfinanzministerium.de/Content/DE/FAQ/e-rechnung.html): aktuelle Orientierung zu B2B-E-Rechnung seit 2025 (Hinweis: FAQ selbst ohne Bindungswirkung).

Aus dieser Recherche werden ohne zusätzlichen Auftrag **keine** finalen Rechtsaussagen abgeleitet; vor produktiver Umsetzung ist fachlich/rechtlich zu prüfen.

---

## 4) Gesamtumfang vs. initiale Umsetzung

- **Gesamtvision:** Backend-Menüs, WooCommerce-Verarbeitung, Ausgangs- und Eingangsrechnungen, Kontierung/Abschreibung, Testmodus/Storno, EÜR-Export, spätere Erweiterungen.
- **Initiale Umsetzung (V1):** Grundgerüst des Plugins mit ersten Backend-Menüpunkten; noch nicht genutzte Menüpunkte können „Implemented Later“-Seiten anzeigen (siehe OPEN-001/OPEN-004).  
  Darüber hinaus werden ohne explizite Priorisierung keine zusätzlichen Funktionspakete automatisch umgesetzt.

---

## 5) Änderungsregel für dieses Dokument

Bei jedem freigegebenen Änderungsauftrag sind betroffene IDs zu aktualisieren, neue Anforderungen mit neuer ID zu ergänzen und erledigte offene Fragen als geklärt zu markieren.


---

## 6) Entwicklungs-/Debug-Hinweis (nicht produktiv)

- Für Entwicklungs- und Testumgebungen existiert das Hilfsskript `reset-tests.php` im WordPress-Root.
- Zweck: Zurücksetzen des Rechnungszähler-Status (`wp_small_business_invoice_counter_state`) sowie Entfernen der zugeordneten Rechnungsnummern-/PDF-Metadaten an WooCommerce-Bestellungen.
- Das Skript ist **nicht** als reguläre Produktivfunktion vorgesehen und darf bei bereits ausgestellten Rechnungen in produktiven Systemen nicht eingesetzt werden.

## 7) Strukturübersicht: Aufteilung der Admin-Klasse

Zur besseren Wartbarkeit wurde die bisher stark gewachsene Admin-Implementierung in fachliche Teil-Dateien aufgeteilt.

- `includes/class-wp-small-business-admin.php`
  - zentrale Admin-Klasse, Hook-Registrierung, gemeinsame Einstellungen/Services, Nummernvergabe- und PDF-Kernlogik
  - bindet die spezialisierten Traits ein
- `includes/admin/trait-wp-small-business-admin-sales-overview.php`
  - Darstellung und Ablauf der Seite "Verkäufe & Ausgangsrechnungen"
  - Pagination/Tabellen-Rendering, Statusmeldungen, chronologische Batch-Vergabe fehlender Rechnungsnummern
- `includes/admin/trait-wp-small-business-admin-invoice-settings-page.php`
  - Darstellung der Seite "PDF-Rechnungen" (Tabs: Einstellungen, Templates, Nummernkreis)
  - Formulare, Felder, Hinweis-/Fehlerausgaben im Settings-Kontext

Ziel der Aufteilung ist ausschließlich die bessere Strukturierung der bestehenden Logik ohne funktionale Erweiterung durch diese Architekturmaßnahme.
## 8) Nachtrag: FR-018 (beauftragt)

- **FR-018 (Bestätigt, beauftragt):** Auf der Seite „Verkäufe & Ausgangsrechnungen“ gibt es Tabs („Übersicht“, „Einstellungen“). Die Übersicht zeigt zusätzlich den WooCommerce-Bestellstatus. Im Einstellungs-Tab wird eine konfigurierbare Checkbox-Liste der für die Bilanzierung zu berücksichtigenden WooCommerce-Status gespeichert. Rechnungen mit nicht ausgewähltem Status bleiben sichtbar, ihr Betrag wird jedoch in der Tabelle durchgestrichen und mit `*` markiert; unterhalb der Tabelle wird der Stern erläutert.

- **FR-018-Erweiterung (Bestätigt, beauftragt):** Im Einstellungs-Tab kann optional aktiviert werden, dass stornierte Rechnungen (`wc-cancelled`) in der Bilanzierung als 0 € behandelt werden. In diesem Fall zeigt die Übersichtsseite bei der betroffenen Bestellung den originalen Betrag durchgestrichen und daneben `0 €`.

- **FR-018-Erweiterung (Bestätigt, beauftragt):** Im Einstellungs-Tab der Seite „Verkäufe & Ausgangsrechnungen“ gibt es eine Auswahl für das Standardkonto der Einnahmen. Die Auswahl verwendet aktive Konten vom Typ „Einnahmen“ aus der Kontenverwaltung; der Wert wird als Plugin-Einstellung gespeichert.
- **FR-018-Erweiterung (Bestätigt, beauftragt):** In der Übersicht der Seite „Verkäufe & Ausgangsrechnungen“ ist je Bestellung eine manuelle Zuordnung des Einnahmenkontos möglich. Ohne manuelle Zuordnung wird das konfigurierte Standard-Einnahmenkonto verwendet; die Zuordnung wird pro Bestellung gespeichert.

- **OPEN-017 (Offen):** Fachliche Klärung erforderlich, ob Storno-/Korrekturbelege sowie Sonderfälle (z. B. Teilrückerstattungen) für die Bilanzierungsrelevanz gesonderte Regeln benötigen. Es wird keine Aussage zur steuerlichen Konformität getroffen.

## 9) Nachtrag: FR-022 (beauftragt)

- **FR-022 (Bestätigt, beauftragt):** Neuer Admin-Bereich „Kontenverwaltung“ mit Tabs „Übersicht“ und „Einstellungen“.
  - **Übersicht:** zeigt ausschließlich aktive Konten in einer paginierten Tabelle mit den Spalten Kontonummer, Bezeichnung, Typ, Vorsteuerkonto, Vorsteuer-Prozentsatz, Umsatzsteuerkonto, Umsatzsteuer-Prozentsatz.
  - **Einstellungen:** erlaubt Anlegen, Bearbeiten, Aktivieren, Deaktivieren und Löschen von Konten.
  - **Validierung/Sicherheit:** serverseitige Validierung, Nonce-Schutz, Capability-Prüfung, sichere POST-Verarbeitung, kontextgerechtes Escaping/Sanitization.
  - **Referenzregeln:** kein Löschen/Deaktivieren bei bestehenden Referenzen; keine Selbstreferenzen; keine Referenzen auf nicht vorhandene oder inaktive Steuerkonten; Referenzkonflikte werden verständlich inkl. referenzierender Konten ausgegeben.
  - **Steuerprozentsätze:** Prozentwert ist nur bei gesetzter Steuerkonto-Verknüpfung erforderlich; `0` ist ein gültiger Wert.

- **DATA-006 (Bestätigt, beauftragt):** Persistente Konten-Datenhaltung mit interner ID und versionierter, idempotenter Migration/Seeding für Standardkonten.

## 10) Nachtrag: FR-006 (beauftragt)

- **FR-006 (Bestätigt, beauftragt):** Eingangsrechnungen/Ausgaben werden im Backend verwaltet.
  - Die Verwaltung bietet eine paginierte Liste sowie Formular zum Anlegen und Bearbeiten.
  - Erfasst werden Belegdatum, aktives Buchungskonto, optionales Vorsteuer-/USt-Konto, externe Lieferantenbeleg-ID, Beschreibung, Betrag, Umsatzsteuerdarstellung und Zahlungsstatus.
  - Jeder Datensatz erhält dauerhaft eine interne Nummer im Format `EB-000001`; Nummern werden in einer eigenen Counter-Tabelle innerhalb einer Datenbanktransaktion mit Sperre vergeben. Die Nummer wird beim Bearbeiten nie verändert und bereits verwendete Nummern werden nicht wiederverwendet.
  - Belege können optional als PDF, JPG, PNG oder WebP mit maximal 10 MB hochgeladen werden.
  - Belege werden außerhalb der WordPress-Mediathek in einem privaten Upload-Unterordner gespeichert und nur über eine nonce- und capabilitygeschützte Admin-Route bereitgestellt.
  - Abschreibungslogik bleibt ausdrücklich außerhalb dieses Umsetzungsschritts. Das Datenmodell enthält ausschließlich erweiterbare allgemeine Beleg- und Kontierungsdaten; ein späteres Anschaffungs-/Abschreibungsmodell kann über zusätzliche Felder oder Tabellen ergänzt werden.

- **OPEN-011 (Teilweise geklärt):** Für Eingangsrechnungen/Ausgaben verwendet die aktuelle Umsetzung einen geschützten Unterordner unter dem WordPress-Upload-Basisverzeichnis, keine Medienbibliothek und eine Admin-Download-Route. Umfang/Retention und rechtliche Aufbewahrung bleiben fachlich offen. Für den Projektabschluss ist eine zusätzliche Funktion für den Bulk-Download des geschützten Ordners vorgesehen.

## 11) Nachtrag: EÜR-Datenaufbereitung (beauftragt)

- Die Seite „EÜR-Datenaufbereitung“ ist eine read-only Backend-Vorschau für einen frei wählbaren Zeitraum.
- Sie konsolidiert konfigurationsrelevante WooCommerce-Verkäufe, Eingangsrechnungen/Ausgaben sowie die jeweilige Kontenzuordnung.
- Verkäufe werden anhand der vorhandenen Status-Einstellungen in „berücksichtigt“ und „nicht berücksichtigt“ getrennt. Die bestehende Storno-/0-€-Option wird angewendet.
- Eingangsbelege werden nach Belegdatum einbezogen. Für diesen Vorbereitungsschritt werden sowohl bezahlte als auch noch nicht bezahlte Eingangsbelege berücksichtigt; eine spätere Zahlungs-/Cashflow-Regel bleibt offen.
- Die Vorschau zeigt Netto-, Steuer-/Vorsteuer- und Bruttobeträge sowie Summen nach Einnahmen-/Ausgaben-Konto.
- Abschreibungen sind in dieser Phase nicht enthalten.
- Der vollständige PDF-Export und rechtliche/steuerliche EÜR-Finalisierung bleiben für spätere Freigabe offen (siehe OPEN-010 und OPEN-013 bis OPEN-016).

## 12) Nachtrag: FR-007 (beauftragt)

- FR-007: Die EÜR-Datenaufbereitung bietet einen geschützten PDF-Download für einen gültigen benutzerdefinierten Zeitraum.
- Der Export verwendet die vorhandene Dompdf-/PDF-Pipeline und keine neue Fremdabhängigkeit.
- Einnahmen werden nur anhand eines verifizierten WooCommerce-Zahlungsdatums (`date_paid`) erfasst. Unbezahlte, fehlgeschlagene oder nicht eindeutig bezahlte Daten werden nicht als Einnahme gezählt und als Datenlücke gekennzeichnet.
- Teil-/Vollrückerstattungen werden separat nach ihrem Erstattungsdatum abgezogen. Zahlung und Erstattung werden nicht doppelt gezählt.
- Netto-, Umsatzsteuer-, Vorsteuer- und Bruttobeträge werden getrennt dargestellt, sofern die zugrunde liegenden Daten eine verlässliche Trennung erlauben.
- Der PDF-Datei ist zu entnehmen, dass es sich um eine interne Auswertung/vorbereitende Darstellung handelt und keine amtliche Anlage EÜR oder steuerrechtlich geprüfte Zuordnung vorliegt.
- Abschreibungen, amtliche EÜR-Zeilenzuordnungen und Steuerberatung bleiben außerhalb dieses Umsetzungsschritts.
