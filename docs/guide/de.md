---
title: Benutzerhandbuch
subtitle: Verbinden Sie Claude, ChatGPT und andere KI-Assistenten mit Ihrem PrestaShop-Shop.
---

## Voraussetzungen <a id="requirements"></a>

| | |
|---|---|
| PrestaShop | 8.0 bis 9.x |
| PHP | 8.1 oder neuer, mit cURL |
| Adresse | HTTPS, aus dem Internet erreichbar |
| Benutzerfreundliche URLs | Eingeschaltet: **Shop-Einstellungen > Traffic & SEO > Benutzerfreundliche URL** |
| Ort | Wurzel einer Domain oder Subdomain, kein Unterordner |
| Multishop | Unterstützt |

## Installation <a id="installation"></a>

![Das Modul hochladen](images/de/01-upload.png)

### Schritt 1 - Das Modul hochladen

**Module > Modul-Verwaltung > Modul hochladen** ①, dann `OSo-MCP-Server-X.Y.Z.zip` ablegen ②.

### Schritt 2 - Die Einstellungen öffnen

**Konfigurieren**. Die Einstellungen stehen unter **Shop-Einstellungen > MCP-Server**, das sich mit einer Karte pro Seite öffnet: Klicken Sie auf eine Karte ①, um ihre Seite zu öffnen. Oben auf jeder Seite führt **Menü** zu den Karten zurück, und die Symbole führen direkt zu einer anderen Seite. Derselbe Knopf **Menü** steht unten.

![Shop-Einstellungen > MCP-Server](images/de/19-cards.png)

Für ein späteres Update laden Sie das neue Zip auf dieselbe Weise hoch. Die Einstellungen bleiben erhalten.

## Konfiguration <a id="configuration"></a>

![Shop-Einstellungen > MCP-Server > Konfiguration](images/de/02-config.png)

### Schritt 1 - Den Server einschalten

**Shop-Einstellungen > MCP-Server > Konfiguration > MCP-Server aktivieren** ①: **Ja**.

Ihn auszuschalten trennt alle verbundenen Assistenten auf einmal.

### Schritt 2 - Die Adresse kopieren

**Shop-Einstellungen > MCP-Server > Konfiguration > Adresse für Ihren Assistenten > Kopieren** ②.

### Schritt 3 - Die Diagnose starten <a id="diagnostic"></a>

**Shop-Einstellungen > MCP-Server > Konfiguration > Diagnose starten** ③.

- Haken: alles in Ordnung
- Warnung: Die Assistenten arbeiten weiter, lesen Sie die Meldung
- Kreuz: Kein Assistent kann sich verbinden, die Meldung sagt, wie es zu beheben ist

![Die Zeile Anmeldeseite, solange die Zustimmungsseite geschlossen ist](images/de/03-diag-off.png)

Die Zeile **Anmeldeseite** ① zeigt eine Warnung, solange die Zustimmungsseite geschlossen ist. Das ist die Grundeinstellung. **Zur Einstellung** ② öffnet sie.

### Optional - Agenten den Server finden lassen <a id="announce"></a>

**Shop-Einstellungen > MCP-Server > Konfiguration > Server für Agenten ankündigen**: standardmäßig **Nein**.

| Eingestellt auf | Was geschieht |
|---|---|
| **Nein** | Nichts verrät einem Fremden, dass Ihr Shop einen MCP-Server hat |
| **Ja** | Ihre Domain veröffentlicht eine MCP Server Card und einen KI-Katalog, und jede Seite Ihres Shops verweist darauf und auf Ihre llms.txt |

- Jeder kann diese Dokumente lesen. Sie nennen dieses Modul, seine Version und die Adresse des Servers.
- Eine Verbindung verlangt weiterhin einen Mitarbeiter und seine Zustimmung.
- Nötig sind benutzerfreundliche URLs und ein Shop an der Wurzel seiner Domain, was die Diagnose prüft.

### Mehrere Shops <a id="several-shops"></a>

Ist der Multishop von PrestaShop eingeschaltet, wählen Sie oben im Back Office, was Sie einstellen: alle Shops, eine Gruppe oder einen Shop. Auf einer Gruppe oder einem Shop hat jede Einstellung ein Kästchen **Eigener Wert auf dieser Ebene**.

| Kästchen | Was der Shop oder die Gruppe verwendet |
|---|---|
| Angekreuzt | Den Wert, den Sie ihm auf dieser Seite geben |
| Leer | Den Wert der Ebene darüber: seine Gruppe, dann alle Shops |

Jedes Kästchen gilt für seine Einstellung: Die anderen folgen weiter der Ebene darüber. Leeren Sie ein Kästchen und **Speichern**, um eine Einstellung zurückzugeben.

## Wer sich verbinden darf <a id="access"></a>

![Shop-Einstellungen > MCP-Server > Verbundene Assistenten > Einstellungen](images/de/04-access.png)

| Einstellung | Pfad | Was zu tun ist |
|---|---|---|
| Zugelassene Mitarbeiter ① | **Verbundene Assistenten > Einstellungen > Mitarbeiter, die einen Assistenten verbinden dürfen** | Lassen Sie **Alle Mitarbeiter**, oder wählen Sie ein Profil. Die Verbindungen der ausgeschlossenen Mitarbeiter enden |
| Zustimmungsseite ② | **Verbundene Assistenten > Einstellungen > Freigabeseite** | **Ja** nur, während Sie einen Assistenten verbinden, danach **Nein** |
| Rücksprungadressen ③ | **Verbundene Assistenten > Einstellungen > Nur diese Rückleitungsadressen zulassen** | Tragen Sie hier ein selbst gehostetes n8n ein, dann **Enter**. Ein entfernter Host beendet die Verbindungen, die ihn nutzen |
| Speichern ④ | **Verbundene Assistenten > Einstellungen > Speichern** | |

Lassen Sie die anderen Einstellungen, wie sie sind.

## Tools und Prompts <a id="tools"></a>

Die Seite zeigt eine Karte für jedes Modul, das Tools veröffentlicht, dann für jedes, das Prompts veröffentlicht. **Werkzeuge verwalten** (oder **Prompts verwalten**) auf einer Karte öffnet die Liste dieses Moduls in einem Fenster, mit seiner Suche und seinem eigenen Knopf **Speichern**.

![Shop-Einstellungen > MCP-Server > Tools und Prompts](images/de/05-tools.png)

| Element | Pfad | Was es tut |
|---|---|---|
| Gruppe ① | **Tools und Prompts > Verfügbare Werkzeuge > Werkzeuge verwalten > Bestellungen - lesen** | Die Gruppen öffnen sich eingeklappt: Klicken Sie auf einen fett gedruckten Namen, um seine Tools zu sehen. Die Schalter der Gruppe halten alle Tools darunter zurück |
| Verbundene Assistenten ② | **Tools und Prompts > Verfügbare Werkzeuge > Werkzeuge verwalten > Verbundene Assistenten** | Ein oder aus für Claude, ChatGPT... |
| Integrierter Assistent ③ | **Tools und Prompts > Verfügbare Werkzeuge > Werkzeuge verwalten > Integrierter Assistent** | Ein oder aus für den Chat im Back Office |

Jede Karte zeigt das Logo des Moduls, seinen Namen und wie viele Tools oder Prompts es veröffentlicht.

| Auf einer Karte | Was es tut |
|---|---|
| **Werkzeuge verwalten** / **Prompts verwalten** | Öffnet die Tools (oder Prompts) dieses Moduls in einem Fenster: suchen, schalten, dann **Speichern** im Fenster |
| Der Schalter | Nur für ein anderes Modul: hält alle seine Tools (oder Prompts) auf einmal zurück, für verbundene Assistenten und den integrierten Assistenten. Wieder eingeschaltet, folgt jedes wieder seinen eigenen Schaltern. Dann **Speichern** |

Tools anderer Module tragen den Namen des Moduls vor ihrem eigenen. Die, die keine eigene Berechtigung verlangen, stehen in **Werkzeuge der Module - lesen** und **Werkzeuge der Module - Änderungen**, ein- und ausgeschaltet wie jede andere Gruppe.

Die Tools und Prompts eines anderen Moduls werden erst angeboten, wenn Sie danach gesucht haben: Klicken Sie auf **Kompatible Module suchen** unter **Tools und Prompts > Einstellungen**. Der Knopf findet die Module, die die Hooks von O'So MCP Server nutzen, und die, die ihre Tools für den MCP-Server von PrestaShop mit PHP-Attributen deklarieren. Die Zeile neben dem Knopf nennt die gefundenen Module und das Datum der Suche. Suchen Sie erneut, nachdem Sie ein solches Modul installiert oder aktualisiert haben: **Konfiguration > Diagnose starten** nennt jedes Modul, das auf eine Suche wartet, mit einem Link zum Knopf. Ein Modul, das auf Ihrer PrestaShop-Version nicht läuft, bleibt außen vor, und die Zeile neben dem Knopf nennt es.

### Kompakter Modus <a id="compact"></a>

![Tools und Prompts > Einstellungen > Kompakte Tool-Liste](images/de/06-compact.png)

| Element | Pfad | Was es tut |
|---|---|---|
| Kompakte Tool-Liste | **Tools und Prompts > Einstellungen > Kompakte Werkzeugliste** | **Ja**: Verbundene Assistenten erhalten sieben Tools und suchen die anderen, wenn sie sie brauchen. **Nein**: Sie erhalten die ganze Liste |

Eines der sieben ändert mehrere Dinge auf einmal: Dreißig zu ändernde Preise sind eine Frage Ihres Assistenten, nicht dreißig. Jedes Element bleibt eine eigene Änderung im [Verlauf](#history).

Aktualisieren Sie nach einer Änderung die Tools der Verbindung in den Einstellungen von ChatGPT. Der integrierte Assistent ist nicht betroffen.

## Dateien <a id="files"></a>

| Richtung | Was geschieht |
|---|---|
| Zum Shop | Der Assistent sendet die Datei selbst: ein Foto, das Sie in ChatGPT angehängt haben, eine Datei, die er erstellt hat, oder eine Webadresse. Kann er das nicht, gibt er Ihnen eine Seite Ihres Back Office, auf der Sie die Datei ablegen |
| Vom Shop | Eine Rechnung, ein Produktfoto oder eine Datei kommt als Anhang der Antwort des Assistenten: Er liest sie oder zeigt sie Ihnen. Kein Link zum Anklicken |

> [!TIP]
> Einem Assistenten, der Code ausführt, kann der Zugriff auf Ihren Shop verwehrt sein. Erlauben Sie die Domain Ihres Shops in seinen Netzwerk- oder Domain-Einstellungen: Dann sendet er Dateien, ohne Sie zu fragen.

## Sicherheitsprotokoll <a id="log"></a>

| Einstellung | Pfad | Was sie tut |
|---|---|---|
| Ein Sicherheitsprotokoll führen | **Sicherheitsprotokoll > Einstellungen > Ein Sicherheitsprotokoll führen** | Verbindungen, Zustimmungen und Ablehnungen, dreißig Tage aufbewahrt. Standardmäßig **Ja** |
| Auch in die Logs von PrestaShop schreiben | **Sicherheitsprotokoll > Einstellungen > Auch in die Protokolle von PrestaShop schreiben** | Jedes Ereignis auch unter **Erweiterte Einstellungen > Log-Dateien**, ohne sein Detail und ohne IP-Adresse. Standardmäßig **Nein**: PrestaShop leert diese Logs nie |
| Den Änderungsverlauf aufbewahren | **Sicherheitsprotokoll > Einstellungen > Den Änderungsverlauf führen** | Was jedes Tool ändert, wird dreißig Tage mit den ersetzten Werten aufbewahrt, damit es rückgängig gemacht werden kann. Standardmäßig **Ja**. **Nein**: Nichts wird aufbewahrt, nichts kann rückgängig gemacht werden |

> [!WARNING]
> **Protokoll leeren** leert nach einer Bestätigung auch den Änderungsverlauf: Nichts, was ein Assistent zuvor geändert hat, lässt sich danach rückgängig machen.

### Änderungsverlauf <a id="history"></a>

Jede Änderung eines Assistenten ist eine Zeile des Protokolls, mit einem Auge am Ende.

![Shop-Einstellungen > MCP-Server > Sicherheitsprotokoll](images/de/20-log.png)

1. Klicken Sie auf das **Auge** einer Zeile.
2. Lesen Sie, was sich geändert hat: das Objekt, das Feld, sein Wert **Vorher** und **Nachher**.
3. Klicken Sie auf **Rückgängig**, um den Aufruf zurückzunehmen, mit allen Änderungen, die er gemacht hat.

![Das Fenster eines Aufrufs](images/de/21-call.png)

| Spalte | Was sie sagt |
|---|---|
| Objekt | Was geändert wurde: ein Artikel, ein Lieferant, eine Einstellung |
| Aktion | **Hinzugefügt**, **Geändert** oder **Gelöscht** |
| Feld, Vorher, Nachher | Der ersetzte Wert und der neue |
| Status | **In Kraft**, **Rückgängig gemacht** mit Datum, oder warum es nicht rückgängig gemacht werden kann |

| Knopf | Was er tut |
|---|---|
| Rückgängig | Nimmt den Aufruf zurück: alle Änderungen, die er gemacht hat, auf einmal |
| Wiederholen | Erscheint, sobald der Aufruf rückgängig gemacht wurde: setzt seine Änderungen wieder ein |

Alles, was ein Tool ändert, lässt sich rückgängig machen: eine Einstellung, eine Bestellung mit ihren Zeilen und ihrem Bestand, eine gelöschte Kategorie, ein Logo oder ein Bild, die Dateien eines Moduls, die durch eine neue Version ersetzt wurden.

Manche Zeilen sagen **Bleibt**: eine E-Mail, die verschickt wurde, eine Zeile des Protokolls. Das Rückgängigmachen des Aufrufs nimmt alles andere zurück und lässt sie stehen.

![Ein Aufruf, der eine E-Mail verschickt hat: Die Nachricht wird zurückgenommen, die E-Mail bleibt](images/de/22-call-stays.png)

Eine Datei wird mit ihrem Pfad und ihrer Größe gezeigt: ein Logo, ein Bild, `robots.txt`.

Was ein Rückgängigmachen stehen lässt, und was dann zu tun ist:

| Was bleibt | Was zu tun ist |
|---|---|
| Ein Wert, der seither erneut geändert wurde: Der neuere Wert bleibt | Machen Sie zuerst die spätere Änderung rückgängig, oder geben Sie den Wert selbst ein |
| Eine verschickte E-Mail: Die Zeile sagt **Bleibt** | Senden Sie dem Kunden eine Korrektur |
| Ein gelöschter Kunde: Passwörter werden nie aufbewahrt | Schalten Sie ein Konto aus, statt es zu löschen: Das lässt sich rückgängig machen. Ein gelöschter Kunde registriert sich neu |
| Ein gelöschter Mitarbeiter oder Webservice-Schlüssel | Legen Sie ihn neu an, mit einem neuen Passwort oder Schlüssel |
| Eine Datei über 64 MB, oder ein Aufruf, der mehr als 256 MB oder 5.000 Dateien berührt: Die Zeile nennt die Größe | Stellen Sie sie aus dem Backup Ihres Shops wieder her |
| Was ein Aufruf über seine ersten 1.000 Änderungen hinaus geändert hat: Eine letzte Zeile sagt, dass es nicht aufbewahrt wurde | **Rückgängig** nimmt die 1.000 aufbewahrten zurück. Stellen Sie den Rest von Hand oder aus dem Backup Ihres Shops wieder her |
| Eine Änderung, die in Masse geschrieben wurde: Die Zeile zeigt die Anweisung, nicht die Werte | Geben Sie die Werte selbst ein, oder stellen Sie sie aus dem Backup Ihres Shops wieder her |
| Eine Zahlung beim Zahlungsanbieter | Erstatten Sie sie dort |

> [!NOTE]
> Passwörter und Schlüssel werden nie im Verlauf aufbewahrt. Wird ein Kunde gelöscht, geht auch, was der Verlauf über ihn hielt.

Sie können auch Ihren Assistenten fragen: *„Was hast du heute geändert?“*, *„Mach die letzte Preisänderung rückgängig.“*

## Rechte der Mitarbeiter <a id="rights"></a>

Ein Assistent erhält die Rechte des Mitarbeiters, der ihn verbunden hat. Nicht mehr.

![Benutzerrechte > Berechtigungen](images/de/access-permissions.png)

**Benutzerrechte > Berechtigungen** > das Profil ① > ankreuzen, was es darf ②.

## Einen Assistenten verbinden <a id="connect"></a>

> [!NOTE]
> Zuerst: **Shop-Einstellungen > MCP-Server > Verbundene Assistenten > Einstellungen > Freigabeseite > Ja > Speichern**. Solange sie geschlossen ist, erhält der Assistent ein „Seite nicht gefunden“.

### Schritt 1 - Die Adresse Ihrem Assistenten geben

Fügen Sie die Adresse aus **Konfiguration > Adresse für Ihren Assistenten** ein. Wo sie einzufügen ist, steht in der Dokumentation jedes Assistenten:

| Assistent | Art | Dokumentation |
|---|---|---|
| Claude (Web, Desktop, Mobil) | Chat | [Custom connectors](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp) |
| ChatGPT | Chat | [Developer mode and MCP apps](https://help.openai.com/en/articles/12584461) |
| Mistral | Chat | [Configuring a custom connector](https://help.mistral.ai/en/articles/393572-configuring-a-custom-connector) |
| Dust | Team-Chat | [Adding an MCP server](https://docs.dust.tt/docs/remote-mcp-server) |
| Claude Code | Kommandozeile | [Connect Claude Code to tools via MCP](https://code.claude.com/docs/en/mcp) |
| Codex (OpenAI) | Kommandozeile | [Model Context Protocol](https://developers.openai.com/codex/mcp) |
| Gemini CLI (Google) | Kommandozeile | [MCP servers with Gemini CLI](https://geminicli.com/docs/tools/mcp-server/) |
| GitHub Copilot CLI | Kommandozeile | [Adding MCP servers](https://docs.github.com/en/copilot/how-tos/copilot-cli/customize-copilot/add-mcp-servers) |
| Cursor | Code-Editor | [Model Context Protocol](https://cursor.com/docs/context/mcp) |
| VS Code (GitHub Copilot) | Code-Editor | [Add MCP servers in VS Code](https://code.visualstudio.com/docs/copilot/customization/mcp-servers) |
| Windsurf (Devin Desktop) | Code-Editor | [MCP servers](https://docs.devin.ai/desktop/devin-local/customizations#mcp-servers) |
| Zed | Code-Editor | [Model Context Protocol](https://zed.dev/docs/ai/mcp) |
| n8n Cloud | Automatisierung | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| n8n selbst gehostet | Automatisierung | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| Make | Automatisierung | [MCP Client](https://apps.make.com/c5ZhYquO55e90hoCJ0rzt) |

### Schritt 2 - Anmelden

![Die Anmeldeseite](images/de/08-signin.png)

Prüfen Sie zuerst **Antworten werden gesendet an**: Es muss Ihr Assistent sein (`claude.ai`, `chatgpt.com`...).

E-Mail ①, Passwort ②, **Ich bin kein Roboter** ③, **Anmelden** ④.

> [!TIP]
> 5 Fehlversuche von einer Adresse, oder 10 auf einem Konto: 15 Minuten gesperrt.

### Schritt 3 - Den Code eingeben

![Die E-Mail](images/de/10-mail-code.png)

![Die Seite des Codes](images/de/09-code.png)

Der Code aus der E-Mail ①, **Bestätigen** ②. Keine E-Mail: Sehen Sie im Spam nach, dann **Neuen Code senden** ③ (nach 30 s, dann 45 s, höchstens 3 Codes).

> [!NOTE]
> In einem Testshop überspringt **Verbundene Assistenten > Einstellungen > Code per E-Mail auf der Freigabeseite > Nein** diesen Schritt: Es wird kein Code verlangt. Lassen Sie **Ja** in einem Shop, der für Kunden geöffnet ist: Ausgeschaltet genügt ein gestohlenes Passwort, um einen Assistenten zu verbinden.

### Schritt 4 - Erlauben

![Die Zustimmungsseite](images/de/11-consent.png)

Prüfen Sie die Adresse ①, lesen Sie die Berechtigungen ②, **Verbindung erlauben** ③.

Eine E-Mail bestätigt die Verbindung:

![Die E-Mail, die bei jeder Verbindung verschickt wird](images/de/12-mail-new.png)

### Schritt 5 - Die Seite wieder schließen

**Shop-Einstellungen > MCP-Server > Verbundene Assistenten > Einstellungen > Freigabeseite > Nein > Speichern**. Der Assistent arbeitet weiter.

## KI-Anbieter <a id="providers"></a>

Die Unternehmen, deren KI Sie nutzen, oder die KI Ihres eigenen Computers. Jeder wird einmal hinzugefügt: Der integrierte Assistent, der Chatbot und das Gedächtnis wählen dann unter ihnen, jeder auf seiner Seite, ohne voneinander abzuhängen.

![Shop-Einstellungen > MCP-Server > KI-Anbieter](images/de/28-providers.png)

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Einen Anbieter hinzufügen ① | **KI-Anbieter > KI-Anbieter hinzufügen** | Wählen Sie das Unternehmen, fügen Sie Ihren API-Schlüssel ein, **Speichern**: Der Schlüssel wird sofort getestet |
| Ihren Computer nutzen ② | **KI-Anbieter > Die KI Ihres Computers verwenden** | Folgen Sie den Schritten auf dem Bildschirm, mit O'So AI Relay |
| Name | **KI-Anbieter > Bearbeiten > Name** | Optional. Nützlich bei zwei Schlüsseln desselben Unternehmens |
| Testen | Der Pfeil neben **Bearbeiten > Schlüssel testen** | Fragt den Anbieter erneut und liest seine Modelle |
| Entfernen | Der Pfeil neben **Bearbeiten > Entfernen** | Abgelehnt, solange etwas ihn nutzt: Wählen Sie dort zuerst einen anderen |

Was die Spalte **Schlüssel** sagt:

| Zeichen | Was es bedeutet |
|---|---|
| **Funktioniert** | Der Anbieter hat den Schlüssel bei der letzten Anfrage angenommen |
| **Schlüssel abgelehnt** | Er hat ihn abgelehnt: Mit diesem Anbieter antwortet nichts, bis Sie einen anderen Schlüssel eingeben |
| **Noch nicht getestet** | Er hat nie geantwortet: Testen Sie ihn erneut |
| **Online** / **Offline** | Ihr Computer: ob O'So AI Relay dort läuft |

Wo Sie einen API-Schlüssel bekommen:

| Anbieter | API-Schlüssel |
|---|---|
| Claude (Anthropic) | [console.anthropic.com/settings/keys](https://console.anthropic.com/settings/keys) |
| ChatGPT (OpenAI) | [platform.openai.com/api-keys](https://platform.openai.com/api-keys) |
| Gemini (Google) | [aistudio.google.com/apikey](https://aistudio.google.com/apikey) |
| Mistral | [console.mistral.ai/api-keys](https://console.mistral.ai/api-keys) |
| DeepSeek | [platform.deepseek.com/api_keys](https://platform.deepseek.com/api_keys) |
| Grok (xAI) | [console.x.ai](https://console.x.ai) |
| Cohere | [dashboard.cohere.com/api-keys](https://dashboard.cohere.com/api-keys) |
| Ollama, LM Studio (auf Ihrem Computer) | Kein Schlüssel: **Die KI Ihres Computers verwenden**, mit [O'So AI Relay](https://github.com/novalo-dev/Somcp-Relay) |

## Integrierter Assistent <a id="builtin"></a>

Ein Chat oben rechts auf jeder Seite des Back Office.

![Der integrierte Assistent](images/de/chat.png)

**Assistent** ①, wählen Sie den Shop ②, geben Sie Ihre Frage ein und senden Sie ③.

Ein Prompt, aus den Vorschlägen oder mit dem **+** des Feldes gewählt, startet eine übliche Aufgabe. Braucht er Angaben, etwa einen Zeitraum, öffnen sich seine Felder über Ihrer Nachricht: Füllen Sie sie aus, dann senden. Die als optional markierten können leer bleiben.

Eine Zeile unter einer Nachricht sagt, wenn etwas schiefging:

| Zeile | Was zu tun ist |
|---|---|
| **Nicht gesendet.** | **Erneut versuchen** sendet die Nachricht und ihre Dateien erneut, **Bearbeiten** setzt sie zurück ins Feld |
| **Keine Antwort.** | **Erneut versuchen** fordert die Antwort erneut an. Ihre Nachricht wird nicht zweimal gesendet |

Sie können sprechen statt tippen: Klicken Sie auf das Mikrofon neben dem Senden-Knopf, sprechen Sie, klicken Sie erneut zum Stoppen. Was Sie sagen, wird ins Feld geschrieben, und Sie senden es selbst. Das Mikrofon erscheint, wo Ihr Browser es kann (Chrome, Edge, Safari, nicht Firefox); das Modul zeichnet nichts auf.

Ein Superadministrator kann den Assistenten bitten, die Einstellungen des Moduls zu lesen, die der Seite **Chatbot** eingeschlossen, und sie zu ändern, jede Änderung nach seiner Zustimmung.

![Shop-Einstellungen > MCP-Server > Integrierter Assistent](images/de/16-builtin.png)

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Einen Assistenten hinzufügen ① | **Integrierter Assistent > Ihre Assistenten > Assistenten hinzufügen** | Wählen Sie einen Ihrer [KI-Anbieter](#providers) und sein Modell |
| Zugelassene Mitarbeiter ② | **Integrierter Assistent > Einstellungen > Mitarbeiter, die den integrierten Assistenten nutzen dürfen** | Lassen, oder ein Profil wählen |
| Monatliche Obergrenze ③ | **Integrierter Assistent > Einstellungen > Monatliche Grenze, alle Assistenten** | Token pro Monat, 0 = keine Obergrenze |

### Geplante Aufgaben <a id="tasks"></a>

Der integrierte Assistent führt seine geplanten Aufgaben aus, wenn der Hoster Ihres Shops eine Adresse aufruft. Eine Adresse für den Shop, gleich wie viele Aufgaben. Bei mehreren Shops hat jeder seine eigene: Wählen Sie den Shop oben im Back Office, bevor Sie sie kopieren.

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Aufzurufende Adresse | **Integrierter Assistent > Geplante Aufgaben > Aufzurufende Adresse** | **Kopieren**, geben Sie sie Ihrem Hoster oder einem Cron-Dienst |
| Zeile für eine Crontab | **Integrierter Assistent > Geplante Aufgaben > Zeile für eine Crontab** | **Kopieren**, fügen Sie sie in die Crontab Ihres Servers ein |
| Aufrufen alle | **Integrierter Assistent > Geplante Aufgaben > Aufrufen alle** | 5, 10, 15, 30 oder 60 Minuten, wie bei Ihrem Hoster eingestellt, dann **Speichern** |
| Letzter Aufruf | **Integrierter Assistent > Geplante Aufgaben > Letzter Aufruf** | Prüfen Sie, dass der Hoster aufruft: **Nie**, bis er es tut |
| Neue Adresse | **Integrierter Assistent > Geplante Aufgaben > Adresse neu erzeugen** | Die alte Adresse endet sofort: Geben Sie die neue Ihrem Hoster |

Jede Aufgabe läuft in einer Unterhaltung des Mitarbeiters, dem sie gehört, nur mit seinen Rechten. Eine Aufgabe, die vor einer Änderung fragt, wartet in dieser Unterhaltung auf seine Zustimmung; eine Aufgabe, die selbstständig handelt, nimmt die Änderung vor.

> [!NOTE]
> Eine Aufgabe ist aktiv und der Hoster hat seit mehr als dem Dreifachen ihres Rhythmus nicht aufgerufen: Der Block und die Diagnose warnen Sie. Prüfen Sie die Zeile der Crontab oder den Cron-Dienst bei Ihrem Hoster.

Fragen Sie im Chat nach der Liste Ihrer geplanten Aufgaben: Sie sehen Ihre eigenen, ein Superadministrator sieht alle Aufgaben des Shops. Bitten Sie den Assistenten, eine Aufgabe anzulegen, zu ändern, zu pausieren, fortzusetzen oder zu löschen: Jede Änderung wartet auf einer Karte auf Ihre Zustimmung, mit **Manuell** oder **Auto** zur Wahl. Eine neue Aufgabe ist **Manuell**, außer Sie wählen **Auto** auf ihrer Karte. Die Uhrzeit ist Ihre, wie Ihr Computer sie liest: Eine Aufgabe in einer anderen Zeitzone nennt diese neben ihrer Uhrzeit, zum Beispiel **(Asia/Tokyo)**.

**Geplante Aufgaben**, unter **Neues Gespräch** im Menü des Chats, öffnet die Liste Ihrer Aufgaben, ohne eine Unterhaltung zu öffnen:

| Element | Was zu tun ist |
|---|---|
| **Pausieren** / **Fortsetzen** | Hält eine Aufgabe an, oder startet sie zu ihrer nächsten Zeit wieder |
| **Bearbeiten** | Öffnet eine neue Unterhaltung mit der begonnenen Anfrage: vervollständigen und senden |
| **Löschen** | Bestätigen, und die Aufgabe ist weg |
| **Neue Aufgabe** | Neben dem Titel der Liste: eine neue Unterhaltung mit der begonnenen Anfrage |

## Chatbot <a id="chatbot"></a>

Ein Chat in Ihrem Shop, der Ihren Kunden antwortet. Er hat seinen eigenen Anbieter, sein eigenes Modell und seine eigenen Grenzen: Der integrierte Assistent Ihrer Mitarbeiter ändert daran nichts.

![Der Chat im Shop](images/de/25-chatbot-shop.png)

### Schritt 1 - Einschalten

![Shop-Einstellungen > MCP-Server > Chatbot](images/de/23-chatbot.png)

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Einschalten ① | **Chatbot > Chatbot im Shop** | **Ja**, dann **Speichern** |
| Anbieter und Modell ② | **Chatbot > Anbieter und Modell** | Wählen Sie einen Ihrer [KI-Anbieter](#providers), dann sein Modell. **Automatisch** nimmt eines aus der Mitte des Angebots. Ohne Anbieter, oder wenn er Ihren Schlüssel abgelehnt hat, ist der Chat nicht in Ihrem Shop, und die Seite sagt warum |
| Anweisungen | **Chatbot > Anweisungen > Bearbeiten** | Ein Block pro Thema, siehe unten |

#### Seine Anweisungen <a id="chatbot-instructions"></a>

![Shop-Einstellungen > MCP-Server > Chatbot > Anweisungen > Bearbeiten](images/de/26-chatbot-instructions.png)

| Block | Was zu schreiben ist |
|---|---|
| **Identität** | Wer er ist: seine Rolle, Ihr Gewerbe, ob er von sich als er oder sie spricht. Er gibt sich nie als Mensch aus |
| **Ton** | Wie er spricht |
| **Was er wissen soll** | Was Ihre Seiten und Ihre Artikel nicht sagen |
| **Was er nicht tun soll** | Was er Ihrem Team überlässt oder nie sagt |
| **Zu vermeidende Wörter** ① | Wörter oder Wendungen, eines pro Zeile oder durch Kommas getrennt. Schreiben Sie jede Form: *leider, es tut mir leid* |

Das Modul sucht die zu vermeidenden Wörter in jeder Antwort, bevor Ihr Kunde sie sieht:

| Einstellung | Was sie tut |
|---|---|
| **Antwort neu schreiben** | Standardmäßig **Ja**: Eine Antwort, die eines dieser Wörter enthält, wird ohne es neu geschrieben. **Nein**: Sie wird gezeigt, wie sie ist |
| **Neu geschrieben von** ② | Der Anbieter und das Modell, die sie neu schreiben. **Der Anbieter des Chatbots**, bis Sie wählen. Ein kleines Modell genügt und kostet weniger |

Eine Antwort wird höchstens einmal neu geschrieben. Ist die neue viel länger, oder ändert sie einen Preis oder einen Link, bleibt die erste. Steht ein Wort der Liste noch da, nimmt das Modul seinen Satz heraus, oder das Wort allein neben einem Preis oder einem Link: Ihr Kunde liest es nie. *désolé* steht auch für *désolée*, *désolés* und *désolées*.

### Schritt 2 - Wählen, was er tun darf

| Element, unter **Chatbot > Was er tun darf** ③ | Auf **Ja** |
|---|---|
| **Shop-Seiten und Kontaktdaten** | Er antwortet aus Ihren eigenen Seiten, Ihren Kontaktdaten, den Öffnungszeiten Ihrer Filialen und Ihren Versanddiensten, mit ihren Fristen und Preisen. Eine Filiale erscheint als Karte mit einem Knopf zum Anrufen |
| **Im Katalog suchen und Produkte zeigen** | Er findet Ihre Artikel und zeigt sie als Karten, mit den Knöpfen, die Sie unten wählen. Er kennt ihre Varianten, Ihre Pakete, Ihre Rabatte und die Rabattcodes, die Sie im Warenkorb zeigen |
| **Den Warenkorb lesen und ändern, wenn der Kunde darum bittet** | Er sagt, was im Warenkorb liegt, fügt einen Artikel hinzu, ändert oder entfernt ihn. Er kann weder bezahlen noch bestellen |
| **Die Bestellungen eines angemeldeten Kunden lesen** | Ein angemeldeter Kunde fragt, wo seine Bestellung ist. Aus, bis Sie es einschalten: Was er liest, wird an den Anbieter gesendet, den Sie gewählt haben |

Der Chatbot kennt die Seite, von der Ihr Kunde schreibt. Auf der Seite eines Artikels kann er fragen *ist dieser vorrätig?*, ohne ihn zu nennen. Ein Artikel oder eine Bestellung, die er nicht sehen darf, wird ihm nie genannt.

**Chatbot > Schaltflächen einer Produktkarte**: Kreuzen Sie die gewünschten Knöpfe an, bringen Sie sie mit den Pfeilen in Ihre Reihenfolge, dann **Speichern**. Bis Sie wählen, hat eine Karte **Bestellen** und **In den Warenkorb**.

| Knopf | Was er tut |
|---|---|
| **Bestellen** | Legt den Artikel in den Warenkorb und geht zur Kasse |
| **In den Warenkorb** | Legt den Artikel in den Warenkorb, der Kunde bleibt auf der Seite |
| **Produkt ansehen** | Öffnet die Seite des Artikels |
| **Frage stellen** | Fragt den Chatbot zu diesem Artikel |
| **Bei Verfügbarkeit melden** | Öffnet die Seite eines nicht vorrätigen Artikels, wo der Kunde seine E-Mail hinterlässt. Braucht das Modul **Mail alerts** (E-Mail-Benachrichtigungen) |

Keiner angekreuzt: Eine Karte öffnet nur den Artikel. Ein Knopf, der für einen Artikel nichts täte, fehlt auf dessen Karte. Ein anderes Modul kann einem Artikel seinen eigenen Knopf, seine Texte oder sein Formular geben, etwa **Angebot anfordern**.

**Chatbot > Variante auf der Karte wählen**: Auf **Ja** wird ein Artikel in mehreren Größen, Farben oder anderen Varianten auf seiner Karte gewählt. Nichts wird für den Kunden gewählt; hat er gewählt, sind Preis, Bild und Knöpfe die seiner Variante. Auf **Nein**, oder ab mehr als 20 Varianten, öffnet die Karte die Seite des Artikels.

Ein Artikel mit Feldern der **Benutzeranpassung** fragt sie auf seiner Karte ab, wenn der Kunde ihn bestellt: seinen Text oder sein Bild. Er kann den Text auch in der Unterhaltung sagen. Bei mehr als 6 Feldern wird auf der Artikelseite ausgefüllt.

![Ein Artikel im Chat: die gewählte Variante, dann ein Text zum Drucken](images/de/31-chatbot-card.png)

### Schritt 3 - Ihm Ihr Aussehen geben

![Shop-Einstellungen > MCP-Server > Chatbot > Aussehen](images/de/24-chatbot-look.png)

**Chatbot > Aussehen** zeigt drei Modelle: **Anwenden** setzt eines in Ihren Shop, **Bearbeiten** öffnet seine Einstellungen mit dem Chat daneben. Ein neuer Chatbot beginnt als **Pille**.

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Aussehen eines Modells | **Chatbot > Aussehen > Bearbeiten** | Seine Farbe, seine Bildschirmseite und die Worte seines Knopfes |
| Platz des Knopfes | **Chatbot > Aussehen > Bearbeiten > Nach oben verschieben um**, **Vom Rand abrücken um** | Pixel, die hinzukommen, wenn ein anderer Knopf Ihres Shops ihn noch verdeckt |
| Name | **Chatbot > Aussehen > Name** | Der Name, den Ihre Kunden oben in der Blase sehen |
| Zeile unter dem Namen | **Chatbot > Aussehen > Zeile unter dem Namen** | Die Worte unter seinem Namen, in jeder Sprache: **Automatischer Assistent**, bis Sie sie ändern |
| Symbol | **Chatbot > Aussehen > Symbol** | Wählen Sie eine Zeichnung oder das Logo des Assistenten, der antwortet, oder **Durchsuchen** für Ihr eigenes Bild: JPEG, PNG, GIF oder WebP, höchstens 512 KB. Ihres steht an erster Stelle, solange Sie es behalten |
| Zeile unten | **Chatbot > Aussehen > Zeile am unteren Rand des Chats** | Der Satz unter dem Feld, in das Ihre Kunden schreiben. Er muss weiterhin sagen, dass die Antworten automatisch sind |

Der Chat neben den Feldern zeigt sofort, was Sie eingeben. Jeder Text hat die Liste Ihrer Sprachen neben sich. Geleert zeigt er wieder die Worte des Moduls.

### Schritt 4 - Ihre Kunden auf jeder Seite begrüßen

![Shop-Einstellungen > MCP-Server > Chatbot > Begrüßung und Fragen](images/de/29-chatbot-welcome.png)

Ein Kunde, der den Chat auf einem Artikel öffnet, hat andere Fragen als einer, der seinen Warenkorb ansieht. Jede Seite hat ihren Titel, ihren Satz und bis zu vier Fragen, bereits in den Sprachen des Moduls geschrieben.

1. **Chatbot > Begrüßung und Fragen > Seite des Shops** ①: Wählen Sie eine Seite.
2. Ändern Sie ihre Texte. Klicken Sie auf einen Knopf von **Wörter, die sich von selbst ändern** ②, um einen Namen zu schreiben, der der Seite folgt.
3. Sehen Sie sich den Chat rechts an, dann **Speichern**.

| Seite des Shops | Wo sie erscheint |
|---|---|
| **Alle Seiten** | Jede Seite ohne eigene Texte, und überall, wo ein Feld einer anderen Seite leer ist |
| **Startseite**, **Kategorie**, **Produktseite**, **Suchergebnisse** | Während der Kunde einen Artikel sucht |
| **Marke**, **Lieferant**, **Angebote**, **Neue Produkte**, **Bestseller** | Die anderen Artikellisten |
| **Warenkorb**, **Bestellung bestätigt**, **Kundenkonto** | Rund um seine Bestellung. Das Konto meint seine Startseite, die Bestellungen, die Gutschriften, die Gutscheine und die Verfolgung einer Bestellung ohne Konto |
| **Inhaltsseite**, **Kontaktseite**, **Filialen**, **Seite nicht gefunden** | Die anderen Seiten |

| Wort | Was an seine Stelle tritt | Auf |
|---|---|---|
| `{shop}` | Der Name Ihres Shops | Allen Seiten |
| `{product}` | Der Name des Artikels | Artikelseite |
| `{category}` | Der Name der Kategorie | Kategorie, Artikelseite |
| `{brand}` | Der Name der Marke | Marke, Artikelseite |
| `{supplier}` | Der Name des Lieferanten | Lieferant |
| `{search}` | Die gesuchten Wörter, höchstens 64 Zeichen | Suchergebnisse |
| `{page}` | Der Titel der Seite | Inhaltsseite |

Eine Frage, die nennt, was die Seite nicht hat, etwa die Marke eines Artikels ohne Marke, wird dort nicht gezeigt.

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Angemeldeter Kunde | **Chatbot > Begrüßung und Fragen > Titel für einen angemeldeten Kunden**, **Geburtstagsnachricht** | Auf jeder Seite gezeigt. `{firstname}` steht für seinen Vornamen |

> [!NOTE]
> Sie hatten Ihren eigenen Satz oder Ihre Fragen geschrieben, bevor die Seiten ihre eigenen hatten? Nach dem Update bleiben sie auf allen Seiten: Füllen Sie die Seiten aus, die Sie ändern wollen.

### Schritt 5 - Festlegen, wer ihn hat, die Grenzen und die Nachrichten

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Kunden | **Chatbot > Limits und Team > Kunden > Bearbeiten** | Pro Kundengruppe: der Chat ein oder aus, **Mehrere Anfragen** ein oder aus, und eine eigene Token-Grenze |
| Grenzen | **Chatbot > Limits und Team > Grenzen** | Token pro Unterhaltung, pro Kunde und für den Shop in 24 Stunden, und für den Shop pro Monat, 0 = keine Grenze. Bis Sie sie ändern: 50.000, 100.000, 500.000 und keine |
| Wohin die Nachrichten gehen | **Chatbot > Limits und Team > Wohin die Nachrichten gehen** | Der Kontakt des Kundenservice. Ein Besucher gibt zuerst eine E-Mail-Adresse an: Existiert ihre Domain nicht, bittet der Chatbot ihn, sie zu prüfen |
| Wenn Ihr Team antwortet | **Chatbot > Limits und Team > Der Chatbot antwortet wieder nach** | Hat Ihr Team geantwortet, schweigt der Chatbot, und jede Nachricht geht so lange an Ihr Team |
| Datenschutzerklärung | **Chatbot > Limits und Team > Datenschutzerklärung** | Die Seite, auf die die Blase verweist, oder **Kein Link** |

Ein Kunde kann sprechen statt tippen: Das Mikrofon neben dem Senden-Knopf schreibt, was er sagt, bis er erneut klickt oder eine Minute nichts sagt, und er sendet es selbst. Das Mikrofon erscheint, wo sein Browser es kann (Chrome, Edge, Safari, nicht Firefox); das Modul zeichnet nichts auf.

Der Chat erscheint nie während des Bestellvorgangs, noch dort, wo ein Kunde sich anmeldet oder seine Angaben, seine Adressen oder eine Rücksendung ausfüllt. Seine Token zählen in seinen eigenen Grenzen, nie in der Obergrenze der Seite **Integrierter Assistent**. Ist eine Grenze erreicht, sagt er Ihrem Kunden, dass er heute nicht mehr antworten kann, und verweist auf Ihre Kontaktseite.

### Die Unterhaltungen lesen

**Chatbot > Gespräche** listet die 100 neuesten, mit ihren Token. Das Auge einer Zeile öffnet eine, **Verlauf anzeigen** öffnet ihren Verlauf im Kundenservice: Die Nachricht dort ist eine Zusammenfassung, und **Unterhaltung mit dem Chatbot ansehen** zeigt das Ganze, wie der Kunde es sah.

![Eine Unterhaltung, mit einer neu geschriebenen Antwort](images/de/27-chatbot-conversation.png)

Eine neu geschriebene Antwort zeigt beide: was Ihr Kunde gelesen hat, und die erste Antwort. Diese sieht er nie.

Eine Anfrage zu einer Bestellung eines angemeldeten Kunden wird bei dieser Bestellung abgelegt: Sie finden sie auch in den Nachrichten der Bestellung.

| Wer schreibt | Was er wiederfindet |
|---|---|
| Ein angemeldeter Kunde | Seine Unterhaltung, auf jedem Gerät |
| Ein Besucher | Seine Unterhaltung, bis er seinen Browser schließt. Meldet er sich an, geht sie mit ihm in sein Konto. Was Ihr Team antwortet, erreicht ihn unter der E-Mail-Adresse, die er angegeben hat |

#### Eine Anfrage oder mehrere <a id="chatbot-requests"></a>

![Shop-Einstellungen > MCP-Server > Chatbot > Grenzen und Team](images/de/30-chatbot-customers.png)

**Chatbot > Limits und Team > Kunden > Bearbeiten > Mehrere Anfragen** entscheidet es für jede Kundengruppe ①:

| Auf | Was ein Kunde der Gruppe hat |
|---|---|
| **Nein**, bis Sie es ändern | Eine Unterhaltung. Erreicht sie **Tokens pro Unterhaltung**, öffnet seine nächste Nachricht von selbst die folgende |
| **Ja** | **Neue Anfrage** beginnt eine weitere neben der, die er hat, und **Meine Anfragen** listet sie alle |

Ein Kunde, der schon mehrere hat, behält **Meine Anfragen** auch auf **Nein**: Er liest weiter, was Ihr Team geantwortet hat.

> [!NOTE]
> Eine Unterhaltung des Chatbots wird zwölf Monate nach ihrer letzten Nachricht aufbewahrt, dann gelöscht: **Chatbot > Limits und Team > Unterhaltungen aufbewahren** wählt weniger (1, 3 oder 6 Monate). Die Unterhaltungen eines Kunden werden mit seinem Konto gelöscht.

## Der MCP-Server von PrestaShop <a id="official"></a>

Ist das MCP-Server-Modul von PrestaShop (`ps_mcp_server`) installiert, werden die Tools und Prompts von O'So MCP Server auch dort angeboten, unter **O'So MCP Server**: sieben Tools, die alle anderen suchen und ausführen, und die Prompts.

1. **Shop-Einstellungen > MCP-Server > Verbundene Assistenten > Einstellungen > Konto für den MCP-Server von PrestaShop**: Wählen Sie das Konto, in dessen Namen die Tools handeln, dann **Speichern**. Bis Sie es ändern, ist es das erste Konto des Shops.
2. Fügen Sie in jenem Modul die Personen hinzu, die sich verbinden dürfen, auf seiner Seite **Members & permissions**. Sie müssen keine Mitarbeiter sein.
3. Verbinden Sie den Assistenten mit jenem Modul, wie dessen eigenes Handbuch es erklärt.

> [!WARNING]
> Jeder, den jenes Modul hereinlässt, handelt als das Konto, das Sie gewählt haben. Wählen Sie eines, das nur die Rechte hat, die sie brauchen.

| Was | Wo | Hinweis |
|---|---|---|
| Welches Konto | **Verbundene Assistenten > Einstellungen > Konto für den MCP-Server von PrestaShop** | Die Tools erhalten seine Rechte, wie unter **Rechte der Mitarbeiter**. **Keiner**: Jedes Tool wird dort abgelehnt |
| Alle Tools auf einmal | Die Zeile von O'So MCP Server in jenem Modul | Ein oder aus |
| Ein Tool | **Tools und Prompts > Verfügbare Werkzeuge > Verbundene Assistenten** | Hier ausgeschaltet, dort ebenfalls abgelehnt |
| Ein Prompt | **Tools und Prompts > Verfügbare Prompts > Verbundene Assistenten** | Hier ausgeschaltet, dort ebenfalls abgelehnt |
| Nur lesen | Die Rolle **Viewer** jenes Moduls | Sucht und liest, ändert nichts |
| Dateien | - | Als Adresse gegeben, die 15 Minuten gilt, nie angehängt |

> [!NOTE]
> Installieren Sie die beiden Module in beliebiger Reihenfolge: Jenes Modul findet O'So MCP Server in beiden Fällen. Fehlt O'So MCP Server auf seiner Seite **Modules & features**, starten Sie die Erkennung erneut auf seiner Seite **Developer options**.

## Für Entwickler <a id="developer"></a>

Ein anderes Modul kann seine eigenen Tools und Prompts über O'So MCP Server veröffentlichen und den Chatbot des Shops ergänzen. Es behält seine Logik: O'So MCP Server kümmert sich um das Protokoll, die Verbindung, die Zustimmungsseite, die Rechte, das Protokoll und Ihre Schalter.

Es gibt zwei Wege, und ein Modul nutzt einen: Ein Modul, das die Hooks unten abonniert hat, wird nur über seine Hooks gelesen. In beiden Fällen nennt das Modul keine Klasse von O'So MCP Server. Der ganze Vertrag, mit einem lauffähigen Beispiel für jeden Weg, steht in [Extending somcp from your own module](https://github.com/novalo-dev/Prestashop-MCP-Server/blob/main/docs/EXTENDING.md) (auf Englisch).

### Mit PHP-Attributen <a id="attributes"></a>

Ein Modul, das auf `isMcpCompliant()` antwortet und öffentliche Methoden seines Ordners `src/` mit `#[PsMcpTool]` oder `#[PsMcpPrompt]` markiert, muss nichts hinzufügen. Es sind die Attribute des MCP-Servers von PrestaShop: Dieselbe Deklaration dient beiden Servern, ab PrestaShop 8.2.

    #[PsMcpTool(
        name: 'count_orders_by_status',
        title: 'Count orders by status',
        description: 'Count the orders of the shop that have a given status.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true),
        meta: [
            'mcp/permission' => ['view', 'AdminOrders'],
            'mcp/scopes' => ['orders.read' => 'Count the orders of this shop by status'],
            'mcp/domain' => 'Modules.Mymodule.Admin',
        ]
    )]
    public function countOrdersByStatus(int $statusId): string

Das Tool wird unter dem Namen des Modulordners, einem Bindestrich und dann seinem eigenen Namen veröffentlicht: `mymodule-count_orders_by_status`. Wofür das Attribut keinen Platz hat, steht in seinem `meta`:

| `meta`-Schlüssel | Auf | Was er sagt |
|---|---|---|
| `mcp/permission` | Tool, Prompt | Das Recht des Back Office, das das Tool verlangt: `['edit', 'AdminOrders']`. Ohne ihn ein Recht auf der Seite Module |
| `mcp/scopes` | Tool, Prompt | Die Berechtigungen, die die Zustimmungsseite zeigt, als Name zu Beschriftung |
| `mcp/files` | Tool | `true`, wenn das Tool eine Datei nimmt |
| `mcp/domain` | Tool, Prompt | Die Übersetzungsdomain seiner Texte, etwa `Modules.Mymodule.Admin` |
| `mcp/tools` | Prompt | Die Tools, die der Prompt nutzt |
| `mcp/icon` | Prompt | Sein Symbol |

`readOnlyHint: true` kennzeichnet ein Tool, das nur liest, `openWorldHint: true` eines, das einen Dienst außerhalb des Shops erreicht.

### Mit Hooks <a id="hooks"></a>

Das Modul registriert bei der Installation die Hooks, die es braucht, und jede Methode gibt ein einfaches Array zurück. Nichts wird aufgerufen, wenn O'So MCP Server nicht installiert ist, und die Reihenfolge der Installation spielt keine Rolle.

| Hook | Was das Modul zurückgibt |
|---|---|
| `actionSomcpRegisterTools` | Seine Tools und die Berechtigungen, die sie verlangen: `['scopes' => [...], 'tools' => [...]]` |
| `actionSomcpRegisterPrompts` | Seine Prompts: `['prompts' => [...]]` |
| `actionSomcpChatbotTools` | Tools für den Chatbot des Shops. Jeder Besucher kann ihn dazu bringen, sie aufzurufen: Geben Sie ihm nur, was ein Besucher auf Ihren eigenen Seiten tun darf |
| `actionSomcpChatbotCardButtons` | Die Knöpfe eines Artikels im Chat, für eine Buchung, ein Abonnement oder ein Angebot |
| `actionSomcpChatbotCardBlocks` | Blöcke auf der Karte eines Artikels: ein Text, eine Liste oder ein Formular, als Daten, nie als Markup |
| `actionSomcpChatbotCardSubmit` | Empfängt das Formular eines Blocks, sobald seine Werte geprüft sind |

Die Methoden der beiden ersten Hooks müssen als `: array` deklariert sein und das Array zurückgeben: Eine Methode, die nichts zurückgibt, veröffentlicht nichts.

### Ihr Modul prüfen <a id="developer-check"></a>

1. Klicken Sie auf **Kompatible Module suchen** unter **Tools und Prompts > Einstellungen**: Ihr Modul wird genannt und hat seine Karte, und **Werkzeuge verwalten** listet seine Tools.
2. Lesen Sie das **Sicherheitsprotokoll**: Keine Zeile `tool_declaration_refused`, `prompt_declaration_refused`, `tool_schema_refused` oder `tool_result_refused` nennt Ihr Modul.
3. Beginnen Sie eine neue Unterhaltung in Ihrem Assistenten: Ihre Tools sind gelistet, und Ihre Prompts stehen in seinem Menü.

## Fehlerbehebung <a id="troubleshooting"></a>

| Problem | Lösung |
|---|---|
| Der Assistent erhält „Seite nicht gefunden“ | **Verbundene Assistenten > Einstellungen > Freigabeseite > Ja** |
| „Zu viele Versuche“ | 15 Minuten warten |
| Kein Code per E-Mail | Spam-Ordner, dann **Erweiterte Einstellungen > E-Mail**, dann **Sicherheitsprotokoll** (`code_mail_failed`). In einem Testshop: **Verbundene Assistenten > Einstellungen > Code per E-Mail auf der Freigabeseite > Nein** |
| Die Verbindung schlägt fehl | **Konfiguration > Diagnose starten** |
| Selbst gehostetes n8n abgelehnt | **Verbundene Assistenten > Einstellungen > Nur diese Rückleitungsadressen zulassen**: Tragen Sie seinen Hostnamen ein |
| Der Assistent hat nach 30 Tagen ohne Nutzung aufgehört | Verbinden Sie ihn erneut |
| O'So MCP Server fehlt im MCP-Server von PrestaShop | **Developer options** jenes Moduls: die Erkennung erneut starten |
| MCP-Server von PrestaShop: „No back office account is chosen“ | **Verbundene Assistenten > Einstellungen > Konto für den MCP-Server von PrestaShop**: Wählen Sie ein aktives Konto |

![Nach zu vielen Versuchen](images/de/18-blocked.png)

## Updates und Hilfe <a id="support"></a>

![Shop-Einstellungen > MCP-Server > Hilfe und Updates](images/de/17-help.png)

| Element | Pfad | Was zu tun ist |
|---|---|---|
| Nach neuen Versionen suchen ① | **Hilfe und Updates > Updates > Nach neuen Versionen suchen** | **Ja**: Das Modul fragt novalo.fr einmal am Tag nach der neuesten Version und den Listen, die seine Seiten zeigen, etwa den Mitwirkenden. **Nein**: Nichts wird gefragt |
| Jetzt suchen ② | **Hilfe und Updates > Updates > Jetzt prüfen** | Ist eine Version erschienen: **Zip herunterladen**, dann [Installation](#installation) |

### Brauchen Sie Hilfe? <a id="help"></a>

Am Ende von **Hilfe und Updates** sammelt **Brauchen Sie Hilfe?** die Wege zu einer Antwort.

| Element | Was es tut |
|---|---|
| **Ein Problem oder eine Idee melden** | Öffnet GitHub, wo das Modul offen entwickelt wird |
| **Dokumentation** | Die Dokumentation der Version, die Sie installiert haben |
| **Quellcode** | Der Code des Moduls auf GitHub |
| Die Zeile mit **Kopieren** | Die Versionen des Moduls, von PrestaShop und von PHP: Fügen Sie sie in Ihre Nachricht ein |

1. Sagen Sie, auf welcher Seite Sie waren und was Sie getan haben.
2. Sagen Sie, was Sie erwartet haben und was stattdessen geschah.
3. Geben Sie den genauen Wortlaut der Fehlermeldung an, oder einen Screenshot.

Nachrichten auf GitHub sind öffentlich: Fügen Sie nie einen Schlüssel, ein Passwort, die Adresse Ihres Back Office oder die Daten eines Kunden ein.

Die Deinstallation löscht alle verbundenen Assistenten und alle Token.
