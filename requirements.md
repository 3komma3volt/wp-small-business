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
| FR-002 | Bestätigt | Es gibt eine eigene Backend-Seite mit sinnvoll gegliederten Untermenüs für Bedienung und Einrichtung. „Journal“ ist der erste Menüpunkt und wird standardmäßig beim Klick auf den Pluginnamen geöffnet. „EÜR-Export“ ist als eigener Menüpunkt verfügbar. Veraltete Platzhalter für „Übersicht“ und „Kontierung & Abschreibung“ werden nicht angezeigt. | Navigationsstruktur im WP-Admin vorhanden und nutzbar; Klick auf „WP Small Business“ öffnet „Journal“, während die EÜR-Datenaufbereitung und der PDF-Download über „EÜR-Export“ erreichbar sind. |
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
| DATA-007 | Bestätigt (beauftragt) | Aufteilungsanteile und verknüpfte Abschreibungsfälle werden als Kinddaten eines bestehenden Eingangsbelegs gespeichert. Sie erhalten keine eigene Eingangsbelegnummer; Originalbeleg und `EB-...`-Nummer bleiben unverändert. | Migration ist rückwärtskompatibel; bestehende, nicht aufgeteilte Belege funktionieren weiter; jeder Abschreibungsfall referenziert eindeutig Beleg und Aufteilungsanteil. |
| DATA-008 | Vorschlag (später) | Steuerliche Berichtsmappings (z. B. EÜR-/USt-Zuordnungen) werden je Steuerjahr versionierbar gespeichert. | Änderungen an Zuordnungen bleiben je Jahr nachvollziehbar; alte Jahre werden durch neue Mappings nicht stillschweigend überschrieben. |

### 3.4 Erweiterungen außerhalb des V1-Kerns

#### 3.4.1 Bestätigte Erweiterungen (beauftragt)

| ID | Typ | Beschreibung | Hinweis |
|---|---|---|---|
| FR-009 | Bestätigt (beauftragt) | Anpassbare Rechnungsvorlagen über ein geeignetes Template-System. | Erste Umsetzung enthält dateibasierte Templates im Plugin/Upload-Ordner, Template-Tab mit Bearbeitung und Neuerstellung sowie Live-Vorschau; Technologie offen, „Jinja“ bleibt nur Beispiel. |
| FR-010 | Bestätigt (beauftragt) | Rechnungen unterstützen Logo sowie konfigurierbare Kopf-/Fußbereiche. | Erste Umsetzung über Einstellungsseite inkl. Medienauswahl/Upload und Logogröße; UI/Template-Konzept wird später erweitert. |
| FR-023 | Bestätigt (beauftragt) | Eingangsbelege bleiben der zentrale Datensatz der Originalrechnung und behalten ihre unveränderliche interne `EB-...`-Nummer. | Aufteilungs-/Abschreibungsdaten ergänzen den Originalbeleg; sie verändern den bestehenden Nummernkreis nicht. |
| FR-024 | Bestätigt (beauftragt) | Ein Eingangsbeleg kann in mehrere buchhalterische Anteile aufgeteilt werden (z. B. Sofortaufwand und Abschreibungsanteile). | Netto- und Steueranteile werden getrennt abgeglichen; eine Restcent-Differenz wird dem letzten Anteil zugewiesen. Aufgeteilte Belege werden nicht zusätzlich als ungeteilter Gesamtbetrag ausgewertet. |
| FR-025 | Bestätigt (beauftragt) | Abschreibungsfälle werden mit dem Quellbeleg und genau einem Aufteilungsanteil verknüpft und erhalten keine eigene Eingangsbelegnummer. | Originalbeleg, Anteil und `EB-...`-Nummer bleiben durchgängig nachvollziehbar. |
| FR-026 | Bestätigt (beauftragt) | Nutzungsdauer und Abschreibungsbeginn werden je Abschreibungsfall erfasst. Der manuell festgelegte abschreibungsfähige Anteil der Anschaffungs-/Herstellungskosten wird linear über die Nutzungsmonate verteilt; die Restcent-Differenz wird dem letzten Monat zugewiesen. Eine Backend-Abschreibungsübersicht zeigt je Fall Quellbeleg, Konto, Basisbetrag, Nutzungsdauer, Zeitraum und aufklappbaren Monatsplan. | Keine feste AfA-Liste und keine automatische Bestimmung des abschreibungsfähigen Betrags; automatische Vorbelegung und Quelldatum des Abschreibungsbeginns bleiben bis Produktentscheidung offen. Sonderabschreibungen werden nicht berechnet. Die gespeicherten Monatsplanbeträge werden nach der bestätigten Zeitraumregel in EÜR-Datenaufbereitung und PDF übernommen, ohne erneute AfA-Berechnung. |
| FR-027 | Bestätigt (beauftragt) | Eingangsrechnungen/Ausgaben können im Bearbeitungsmodus über einen roten Storno-Button am unteren Formularrand storniert werden und bleiben anschließend in der Übersicht erhalten. Eine Sicherheitsabfrage bestätigt die Aktion. Storno ist vom Zahlungsstatus getrennt; stornierte Belege sind gegen erneutes Speichern gesperrt. | Das Storno-Merkmal wird nach Bestätigung noncegeschützt persistent gespeichert und in der Liste sichtbar dargestellt; die Sperre gilt in Oberfläche und Datenhaltung; der „Neueingabe“-Button ist nicht vorhanden; der Ausschluss stornierter Beträge aus der Bilanzierung wird in einem späteren Schritt umgesetzt. |
| FR-030 | Bestätigt (beauftragt) | Ein eigener read-only Journal-Bereich listet Verkäufe, Rückerstattungen, Eingangsbelege/Ausgaben und monatliche Abschreibungszeilen chronologisch mit Filter/Suche, Summenübersicht und Drill-down auf Belege/Details. | Filter nach Zeitraum/Konto/Art/Status funktionieren konsistent; Summen entsprechen exakt den gefilterten Einträgen. Aufgeteilte Belege werden je Anteil dargestellt. Abschreibungsanteile erscheinen ausschließlich als monatliche AfA-Zeilen, nicht zusätzlich als Quellbetrag. |

#### 3.4.2 Vorschläge für spätere Erweiterungen (nicht beauftragt)

| ID | Typ | Beschreibung | Hinweis |
|---|---|---|---|
| FR-011 | Vorschlag (später) | QR-Codes für SEPA- oder PayPal-Zahlungen auf Rechnungen. | Als Erweiterungsoption geplant. |
| FR-012 | Vorschlag (später) | Erkennung maschinenlesbarer E-Rechnungsdaten in hochgeladenen PDFs mit Feldvorbefüllung. | Nur bei zuverlässiger Erkennung; Benutzerprüfung erforderlich. |
| FR-013 | Vorschlag (teilweise konkretisiert) | Unterstützung von Kontierung/Kontenrahmen-Auswahl und Abschreibungsfällen (z. B. GWG). | Die beauftragten Basisfälle zu aufteilbaren Eingangsbelegen und verknüpften Abschreibungen sind in FR-023 bis FR-026 konkretisiert; weitere Kontenrahmen-/Abschreibungsvarianten bleiben Vorschlag. |
| FR-028 | Vorschlag (später) | Es gibt eine geführte Ersteinrichtung für Unternehmensprofil, Geschäftsjahr, grundlegende Steuer-/USt-Einstellungen und initiale Kontenbasis. | Vor der ersten Buchung sind die Mindestparameter vollständig erfasst; ein nutzbares Start-Setup ist ohne manuelle DB-Eingriffe möglich. |
| FR-029 | Vorschlag (später) | Buchungsvorlagen unterstützen wiederkehrende Einnahmen-/Ausgabenmuster; Vorlagen können aus bestehenden Buchungen abgeleitet werden. | Vorlagen übernehmen mindestens Konto, Steuerbehandlung, Betrag und Beschreibung; Änderungen an Vorlagen verändern keine bereits erzeugten Buchungen. |
| FR-031 | Nicht vorgesehen | Ein separater USt-VA-Arbeitsbericht bereitet Bemessungsgrundlagen und Steuerbeträge je Zeitraum nach konfigurierter Zuordnung auf. | Aktuell nicht vorgesehen; die Funktion wird bis auf gesonderten Änderungsauftrag nicht umgesetzt oder weiter priorisiert. |
| FR-032 | Vorschlag (später) | Ein Anlagenverzeichnis als eigener Bericht zeigt Anlagenstamm, Verlauf und periodische Auswertungen. | Anlagen sind mit Quellbelegen verknüpft; Bericht ist pro Geschäftsjahr reproduzierbar und als Arbeitsdokument exportierbar. |
| FR-033 | Vorschlag (später) | Import/Export unterstützt strukturierte Formate (mindestens CSV; optional XML/JSON) mit Feldzuordnung, Vorschau und Fehlerprotokoll. | Im-/Exportläufe sind protokolliert; Dublettenrisiken werden angezeigt; exportierte Datensätze bleiben maschinenlesbar und nachvollziehbar versioniert. |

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
| OPEN-008 | Teilweise geklärt | Festgelegt: GWG-Grenze bleibt konfigurierbar (Standard `800,00 € netto`); Nutzungsdauer wird je Abschreibungsfall erfasst (keine feste AfA-Liste); Bestandsanlagen werden in der aktuellen Version ignoriert; Neuanlagen basieren auf Eingangsrechnungen; Abschreibungsfälle erhalten keine eigene `EB-...`-Nummer; Sonderabschreibungen sind nicht geplant; der abschreibungsfähige Anteil wird manuell erfasst und linear über die Monate verteilt. Offen bleibt ausschließlich die automatische Vorbelegung des Abschreibungsbeginns inkl. Quelldatum. |
| OPEN-009 | Offen | Wann endet der Testmodus, und welche Bedingungen steuern den Übergang in den produktiven Modus? |
| OPEN-010 | Offen | Welche Berechnungsregeln/Inhalte muss der EÜR-PDF-Export konkret enthalten? |
| OPEN-011 | Geklärt (beauftragt, umgesetzt) | Die aktuelle Umsetzung nutzt einen geschützten Upload-Unterordner sowie capability- und noncegeschützte Admin-Downloads statt der Medienbibliothek. Der Bulk-Download umfasst alle gespeicherten Eingangsbelege und liefert deren Dateien mit interner Belegnummer als ZIP-Archiv; bei fehlender oder unlesbarer Datei wird kein unvollständiges Archiv erzeugt. Retention und rechtliche Aufbewahrung bleiben separate fachliche Prüfpunkte unter OPEN-013. |
| OPEN-012 | Offen | Welche DB-Entscheidungen sollen früh festgelegt werden, um spätere Migrationen zu minimieren? |
| OPEN-017 | Offen | Fachliche Klärung erforderlich, ob Storno-/Korrekturbelege sowie Sonderfälle (z. B. Teilrückerstattungen) für die Bilanzierungsrelevanz gesonderte Regeln benötigen. Es wird keine Aussage zur steuerlichen Konformität getroffen. |
| OPEN-018 | Geklärt | Aufgeteilte Netto- und Steueranteile werden jeweils getrennt gegen die entsprechenden berechneten Werte des Originalbelegs abgeglichen. |
| OPEN-019 | Geklärt | Jeder Aufteilungsanteil benötigt ein aktives Buchungskonto; Vorsteuer-/USt-Konten bleiben optional und werden wie beim bisherigen Eingangsbeleg validiert. |
| OPEN-020 | Geklärt | Bei Betrags- oder Monatsaufteilung wird die Restcent-Differenz dem letzten Anteil bzw. letzten Nutzungsmonat zugewiesen. |
| OPEN-021 | Geklärt | Nach erstmaligem Speichern einer Aufteilung sind Belegsumme, Kontierung des Gesamtbelegs sowie Anteile/Abschreibungsfälle für diesen Beleg nicht mehr änderbar oder löschbar. Erlaubte Metadaten-/Belegdatei-Pflege darf die Nummer und historische Zuordnung nicht verändern. |
| OPEN-022 | Geklärt und beauftragt | In der EÜR-Auswertung wird bei aufgeteilten Belegen jeder Sofortaufwand-Anteil einmalig nach Belegdatum und Kontierung berücksichtigt. Abschreibungsfälle werden separat als Betriebsausgabe/AfA ausgewiesen: ausschließlich gespeicherte Monatsplanbeträge, deren Abschreibungsmonat den gewählten Zeitraum berührt. Angebrochene Monate werden nicht anteilig berechnet; der Restcent bleibt dem letzten Planmonat zugeordnet. Der Abschreibungsanteil darf weder als Sofortaufwand noch als voller Originalbeleg zusätzlich eingehen. |
| OPEN-023 | Geklärt (Scope) | Für FR-023 bis FR-026 wurde ein gesonderter Umsetzungsauftrag erteilt; die Erweiterung ist nicht rückwirkend Teil früherer Aufträge. |
| OPEN-024 | Nicht vorgesehen / ignorieren | Die Feld-/Zeilenzuordnungen und Prüfregeln für einen USt-VA-Arbeitsbericht werden aktuell nicht entschieden oder umgesetzt. |
| OPEN-025 | Offen | Welche verbindlichen fachlichen Regeln und Ausweislogiken gelten für das Anlagenverzeichnis je Steuerjahr? |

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
- **FR-018-Datenfluss:** Ausgangsrechnung, Journal und EÜR verwenden denselben Resolver für das Einnahmenkonto. Das bei Rechnungserstellung wirksame Standardkonto wird als Bestellmetadatum gespeichert. Bestehende Rechnungen ohne oder mit ungültigem Konto-Metadatum verwenden den validierten Standardkonto-Fallback; bestehende gültige manuelle Zuordnungen bleiben erhalten.

- Hinweis: OPEN-017 ist zentral in Abschnitt 3.6 geführt.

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
  - Die Verwaltung ist in die Tabs „Übersicht“ und „Ausgabe erfassen“ gegliedert und bietet dort eine paginierte Liste sowie ein Formular zum Anlegen und Bearbeiten.
  - Für Aufteilungsanteile werden Netto- und Steuerbetrag getrennt bezeichnet und in € erfasst. Abschreibungsdaten werden nur für Anteile der Art „Abschreibungsfall“ angezeigt; versehentlich hinzugefügte Anteile ab der dritten Zeile können vor dem Speichern entfernt werden. Alternativ erscheint „Gesamten Beleg als Abschreibungsfall erfassen“ als eigener Listenpunkt; seine Detailfelder sind bei nicht aktivierter Option ausgeblendet. Eine Abschreibung kann so den vollständigen, nicht aufgeteilten Beleg erfassen.
  - Die Übersicht kennzeichnet aufgeteilte Eingangsbelege mit der Anzahl ihrer Anteile sowie nicht aufgeteilte, vollständig als Abschreibung erfasste Belege.
  - Erfasst werden Belegdatum, aktives Buchungskonto, optionales Vorsteuer-/USt-Konto, externe Lieferantenbeleg-ID, Beschreibung, Betrag, Umsatzsteuerdarstellung und Zahlungsstatus.
  - Jeder Datensatz erhält dauerhaft eine interne Nummer im Format `EB-000001`; Nummern werden in einer eigenen Counter-Tabelle innerhalb einer Datenbanktransaktion mit Sperre vergeben. Die Nummer wird beim Bearbeiten nie verändert und bereits verwendete Nummern werden nicht wiederverwendet.
  - Belege können optional als PDF, JPG, PNG oder WebP mit maximal 10 MB hochgeladen werden.
  - Belege werden außerhalb der WordPress-Mediathek in einem privaten Upload-Unterordner gespeichert und nur über nonce- und capabilitygeschützte Admin-Routen bereitgestellt. Berechtigte Benutzer können zusätzlich alle gespeicherten Belegdateien gesammelt als ZIP herunterladen.
  - Abschreibungslogik bleibt ausdrücklich außerhalb dieses Umsetzungsschritts. Das Datenmodell enthält ausschließlich erweiterbare allgemeine Beleg- und Kontierungsdaten; ein späteres Anschaffungs-/Abschreibungsmodell kann über zusätzliche Felder oder Tabellen ergänzt werden.
  - Erweiterungen um Abschreibungsfälle und Aufteilung gemischter Rechnungen wurden mit FR-023 bis FR-026 separat beauftragt und sind keine rückwirkende Änderung dieses ursprünglichen FR-006-Auftrags.

- **OPEN-011 (Geklärt, beauftragt und umgesetzt):** Für Eingangsrechnungen/Ausgaben verwendet die Umsetzung einen geschützten Unterordner unter dem WordPress-Upload-Basisverzeichnis, keine Medienbibliothek und capability-/noncegeschützte Admin-Download-Routen. Der Bulk-Download erzeugt ein ZIP aller gespeicherten Belegdateien mit `EB-...`-Nummer im Dateinamen; bei fehlenden Dateien, leerer Belegablage oder nicht verfügbarer ZIP-Unterstützung wird verständlich abgebrochen. Retention und rechtliche Aufbewahrung bleiben als separate fachliche Prüfpunkte offen.

## 11) Nachtrag: EÜR-Datenaufbereitung (beauftragt)

- Die Seite „EÜR-Datenaufbereitung“ ist eine read-only Backend-Vorschau für einen frei wählbaren Zeitraum.
- Sie konsolidiert konfigurationsrelevante WooCommerce-Verkäufe, Eingangsrechnungen/Ausgaben sowie die jeweilige Kontenzuordnung.
- Verkäufe werden anhand der vorhandenen Status-Einstellungen in „berücksichtigt“ und „nicht berücksichtigt“ getrennt. Die bestehende Storno-/0-€-Option wird angewendet.
- Eingangsbelege werden nach Belegdatum einbezogen. Für diesen Vorbereitungsschritt werden sowohl bezahlte als auch noch nicht bezahlte Eingangsbelege berücksichtigt; eine spätere Zahlungs-/Cashflow-Regel bleibt offen.
- Die Vorschau zeigt Netto-, Steuer-/Vorsteuer- und Bruttobeträge sowie Summen nach Einnahmen-/Ausgaben-Konto.
- Bei aufgeteilten Eingangsbelegen wird statt des Original-Gesamtbetrags ausschließlich jeder Sofortaufwand-Anteil einmal in seiner Anteils-Kontierung berücksichtigt.
- Vorhandene Abschreibungsfälle werden separat als Betriebsausgabe/AfA ausgewiesen. Es werden ausschließlich unveränderte Monatsplanbeträge übernommen, deren Abschreibungsmonat den gewählten Zeitraum berührt; angebrochene Monate werden vollständig und nicht anteilig berechnet.
- EÜR-Datenaufbereitung und PDF verwenden dieselbe gefilterte AfA-Summe und dieselben Fall-/Monatsdetails aus Quelle, Konto und Monatsplan. Das PDF enthält keine eigene AfA-Berechnung.
- Abschreibungsanteile werden weder zusätzlich als Sofortaufwand noch als voller Originalbeleg berücksichtigt. Die Restcent-Regel des bestehenden Monatsplans bleibt unverändert.
- Die rechtliche/steuerliche EÜR-Finalisierung bleibt für spätere Freigabe offen (siehe OPEN-010 und OPEN-013 bis OPEN-016).

## 12) Nachtrag: FR-007 (beauftragt)

- FR-007: Die EÜR-Datenaufbereitung bietet einen geschützten PDF-Download für einen gültigen benutzerdefinierten Zeitraum.
- Der Export verwendet die vorhandene Dompdf-/PDF-Pipeline und keine neue Fremdabhängigkeit.
- WooCommerce-Versandkosten werden in Rechnungsvorschau und exportierter Rechnung als separate Position angezeigt, sofern der Versandbetrag größer als null ist. Die Gesamtsumme bleibt die WooCommerce-Bestellsumme. Der JavaScript-Renderer der Live-Vorschau erhält dieselben Versand-Platzhalter wie der PDF-Renderer. Die Template-Platzhalter-Tabelle dokumentiert `{{shipping_label}}` und `{{shipping_total}}` samt bedingter Section. Der Download verwendet die aktuelle Rechnungsvorlage und übernimmt keinen veralteten gespeicherten PDF-Stand.
- Für PDF-Rechnungen steht der Fußtext als feste Seitenfußzeile am unteren Rand jeder Seite (auch bei mehrseitigen Rechnungen). Die Vorschau im Einstellungsbereich rendert als echtes PDF über dieselbe Dompdf-Pipeline wie der Export, sodass Seitenumbrüche und Fußzeilenpositionierung übereinstimmen.
- Der konfigurierbare Kopftext wird im Rechnungs-Header ausgegeben (nicht mehr im Inhaltsbereich), sodass Kopf-/Fußbereich konsistent getrennt sind.
- In der PDF-Template-Vorschau wird bei fehlendem Rechnungslogo ein beispielhaftes Platzhalterbild angezeigt, damit die Logo-Fläche sichtbar bleibt.
- Einnahmen werden nur anhand eines verifizierten WooCommerce-Zahlungsdatums (`date_paid`) erfasst. Unbezahlte, fehlgeschlagene oder nicht eindeutig bezahlte Daten werden nicht als Einnahme gezählt und als Datenlücke gekennzeichnet.
- Teil-/Vollrückerstattungen werden separat nach ihrem Erstattungsdatum abgezogen. Zahlung und Erstattung werden nicht doppelt gezählt.
- Netto-, Umsatzsteuer-, Vorsteuer- und Bruttobeträge werden getrennt dargestellt, sofern die zugrunde liegenden Daten eine verlässliche Trennung erlauben.
- Der PDF-Datei ist zu entnehmen, dass es sich um eine interne Auswertung/vorbereitende Darstellung handelt und keine amtliche Anlage EÜR oder steuerrechtlich geprüfte Zuordnung vorliegt.
- Der PDF-Export weist die Summe der im Zeitraum berücksichtigten Monatsplanbeträge separat als Betriebsausgabe/AfA aus und zeigt Quellbeleg, Konto und die berücksichtigten Monatsbeträge je Abschreibungsfall. Grundlage sind ausschließlich die bereits aufbereiteten EÜR-Daten.
- Amtliche EÜR-Zeilenzuordnungen, eine eigene AfA-Berechnung im PDF, Sonderabschreibungen und Steuerberatung bleiben außerhalb dieses Umsetzungsschritts.

## 13) Nachtrag: Admin-Navigation Einstellungen (beauftragt)

- Es gibt einen zentralen Bereich „Einstellungen“ mit Unter-Tabs:
  - „Firma“
  - „PDF-Rechnung“
  - „Kontenverwaltung“
  - „Abschreibungen“
- „Firma“ enthält die bearbeitbaren Felder für `Firmenname` und `Firmenanschrift` aus den PDF-Rechnungseinstellungen.
- Die Firmeneinstellungen unterstützen zusätzlich Bankdaten (`Kontoinhaber`, `Bankname`, `IBAN`, `BIC`, `Kontonummer`, `Bankleitzahl/Sort Code`). Ein Button importiert das erste gültige Konto aus WooCommerce `woocommerce_bacs_accounts` in die Formularfelder; der Import speichert nicht unmittelbar. Bei fehlenden Daten wird eine verständliche Rückmeldung angezeigt. Bestehende Firmendaten bleiben beim Hinzufügen der Felder erhalten.
- Für PDF-Templates stehen die gespeicherten Bankdaten als Platzhalter `{{bank_account_name}}`, `{{bank_name}}`, `{{iban}}`, `{{bic}}`, `{{account_number}}` und `{{sort_code}}` zur Verfügung. Die Platzhalterbeschreibung im Template-Editor ist ein- und ausklappbar.
- Im Bereich „PDF-Rechnung“ bleiben die bisherigen Unter-Tabs „Einstellungen“, „Templates“ und „Rechnungsnummernkreis“ erhalten; Firmenname und Anschrift sind dort nicht mehr bearbeitbar.
- Im Bereich „Kontenverwaltung“ bleiben die bisherigen Unter-Tabs „Übersicht“ und „Einstellungen“ erhalten.
- Bestehende gespeicherte Werte bleiben unverändert und werden weiterhin in PDF-Rechnungen sowie EÜR-PDF-Auswertungen verwendet.

## 14) Nachtrag: Abschreibungseinstellungen (beauftragt)

- Unter „Einstellungen“ gibt es einen zusätzlichen Tab „Abschreibungen“.
- Dort wird die GWG-Grenze als Netto-Betrag konfigurierbar gepflegt.
- Standardwert ist `800,00 € netto`.
- Abschreibungslogik, GWG-Klassifikation und Abschreibungsflächen werden durch diese Einstellung noch nicht implementiert.
- Die GWG-Einstellung bleibt auch für die geplante Erweiterung ein konfigurierbarer Grenzwert; die Einstellung allein erzeugt keine automatische GWG-/Abschreibungszuordnung ohne gesonderten Umsetzungsauftrag.
- Die separat beauftragte Abschreibungsfunktion liest die GWG-Grenze nicht als automatische Klassifikationsregel; jeder Abschreibungsfall wird bewusst und mit individuellen Daten angelegt.

## 15) Nachtrag: Referenzabgleich zu ähnlicher EÜR-Software (Analysebasis)

- Auf Basis eines Funktionsabgleichs wurden potenzielle Erweiterungen als **Vorschlag (später)** über FR-028, FR-029, FR-032, FR-033 sowie DATA-008 und OPEN-025 ergänzt. FR-030 ist separat bestätigt und beauftragt; FR-031 und OPEN-024 sind aktuell nicht vorgesehen.
- Die übrigen Ergänzungen sind bewusst **nicht** als beauftragt markiert und erweitern den Umsetzungsumfang nicht automatisch.
- Prüfung auf Entfernungen: Aktuell werden **keine bestehenden bestätigten Anforderungen entfernt**, da sie laufende oder bereits beauftragte Funktionsstände dokumentieren und für Nachvollziehbarkeit/Migration relevant bleiben.

## 16) Nachtrag: FR-030 Journal (beauftragt)

- Der Journal-Bereich ist read-only und verändert keine Quellbuchungen, Belege, Nummernkreise oder bestehenden EÜR-Auswertungen.
- Journalzeilen verwenden folgende Granularität:
  - Verkäufe als einzelne WooCommerce-Bestellung
  - Rückerstattungen als negative Korrekturzeile
  - nicht aufgeteilte Eingangsbelege als einzelne Zeile
  - aufgeteilte Eingangsbelege je Sofortaufwand-Anteil ohne zusätzlichen Gesamtbetrag
  - Abschreibungsfälle ausschließlich als monatliche AfA-Zeilen; der zugehörige Abschreibungsanteil wird nicht zusätzlich wertmäßig geführt
- Datumslogik:
  - Verkauf: Rechnungs-Ausstellungsdatum, Fallback auf Bestelldatum
  - Rückerstattung: Erstattungs-/Erstellungsdatum der Rückerstattung
  - Eingangsbeleg: Belegdatum
  - Abschreibung: Datum des jeweiligen Monatsplans
- Die Summen über Netto, Steuer und Brutto umfassen exakt alle gefilterten sichtbaren Journalzeilen und werden unabhängig von der Pagination aus dem vollständigen Filterergebnis gebildet.
- Stornierte und andersweitig gekennzeichnete Datensätze bleiben sichtbar und können über den Status gefiltert werden.
- Monatliche Abschreibungszeilen werden im Journal angezeigt. Die EÜR-Auswertung übernimmt dieselben vorhandenen Monatsplanbeträge nach ihrer eigenen bestätigten Zeitraumregel, jedoch ohne Kopplung an Journal-Pagination oder -Filter.
