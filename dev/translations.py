#!/usr/bin/env python3
# Builds the four XLF files from one table, so that a string can never exist in
# one language and be missing from another.
#
# Usage: python3 dev/translations.py
# Add the English string as the key and its French, Spanish and German forms as
# the tuple, run the script, commit the table and the regenerated files together.
# Never edit the XLF files by hand: the next run overwrites them.
import hashlib, html, json, os

T = {
"O'So MCP Server": (
 "O'So MCP Server",
 "O'So MCP Server",
 "O'So MCP Server"),
"Lets AI assistants such as Claude, ChatGPT or Mistral connect to this shop, with each employee approving what they may do.": (
 "Permet aux assistants IA comme Claude, ChatGPT ou Mistral de se connecter à cette boutique, chaque employé validant ce qu'ils ont le droit de faire.",
 "Permite que asistentes de IA como Claude, ChatGPT o Mistral se conecten a esta tienda, y cada empleado aprueba lo que pueden hacer.",
 "Ermöglicht KI-Assistenten wie Claude, ChatGPT oder Mistral, sich mit diesem Shop zu verbinden, wobei jeder Mitarbeiter freigibt, was sie tun dürfen."),
"Uninstalling deletes every connected assistant, approval and token. Assistants connected right now lose their access immediately. Continue?": (
 "La désinstallation supprime tous les assistants connectés, les autorisations et les jetons. Les assistants connectés en ce moment perdent leur accès immédiatement. Continuer ?",
 "La desinstalación elimina todos los asistentes conectados, las autorizaciones y los tokens. Los asistentes conectados ahora mismo pierden su acceso de inmediato. ¿Continuar?",
 "Bei der Deinstallation werden alle verbundenen Assistenten, Freigaben und Token gelöscht. Aktuell verbundene Assistenten verlieren sofort ihren Zugang. Fortfahren?"),
"The %hook% hook could not be registered, and the module cannot answer without it.": (
 "Le hook %hook% n'a pas pu être enregistré, et le module ne peut pas répondre sans lui.",
 "No se ha podido registrar el hook %hook%, y el módulo no puede responder sin él.",
 "Der Hook %hook% konnte nicht registriert werden, und ohne ihn kann das Modul nicht antworten."),
"The module tables could not be created.": (
 "Les tables du module n'ont pas pu être créées.",
 "No se han podido crear las tablas del módulo.",
 "Die Tabellen des Moduls konnten nicht angelegt werden."),
"The module pages could not be installed.": (
 "Les pages du module n'ont pas pu être installées.",
 "No se han podido instalar las páginas del módulo.",
 "Die Seiten des Moduls konnten nicht installiert werden."),
"The assistant has been disconnected.": (
 "L'assistant a été déconnecté.",
 "El asistente ha sido desconectado.",
 "Der Assistent wurde getrennt."),
"The log and the history of changes have been emptied.": (
 "Le journal et l'historique des modifications ont été vidés.",
 "El registro y el historial de cambios se han vaciado.",
 "Das Protokoll und der Änderungsverlauf wurden geleert."),
"The log and the history of changes will be emptied: nothing an assistant changed can be undone afterwards. Continue?": (
 "Le journal et l'historique des modifications seront vidés : plus rien de ce qu'un assistant a modifié ne pourra être annulé ensuite. Continuer ?",
 "El registro y el historial de cambios se vaciarán: después no se podrá deshacer nada de lo que un asistente haya cambiado. ¿Continuar?",
 "Das Protokoll und der Änderungsverlauf werden geleert: Danach lässt sich nichts mehr rückgängig machen, was ein Assistent geändert hat. Fortfahren?"),
"Connections ended, as their application or their employee is no longer allowed: %count%.": (
 "Connexions terminées, car leur application ou leur employé n'est plus autorisé : %count%.",
 "Conexiones terminadas, porque su aplicación o su empleado ya no está permitido: %count%.",
 "Beendete Verbindungen, da ihre Anwendung oder ihr Mitarbeiter nicht mehr erlaubt ist: %count%."),
"Settings saved.": (
 "Réglages enregistrés.",
 "Ajustes guardados.",
 "Einstellungen gespeichert."),
"This connection request has expired or has already been answered. Start the connection again from your assistant.": (
 "Cette demande de connexion a expiré ou a déjà reçu une réponse. Relancez la connexion depuis votre assistant.",
 "Esta solicitud de conexión ha caducado o ya ha sido respondida. Vuelva a iniciar la conexión desde su asistente.",
 "Diese Verbindungsanfrage ist abgelaufen oder wurde bereits beantwortet. Starten Sie die Verbindung erneut aus Ihrem Assistenten."),
"Sign in with your back office account to see what it asks for and answer.": (
 "Connectez-vous avec votre compte du back-office pour voir ce qu'elle demande et répondre.",
 "Inicie sesión con su cuenta del back office para ver lo que solicita y responder.",
 "Melden Sie sich mit Ihrem Backoffice-Konto an, um zu sehen, was sie anfragt, und zu antworten."),
"Email address": (
 "Adresse e-mail",
 "Dirección de correo electrónico",
 "E-Mail-Adresse"),
"Password": (
 "Mot de passe",
 "Contraseña",
 "Passwort"),
"Sign in": (
 "Se connecter",
 "Iniciar sesión",
 "Anmelden"),
"These sign-in details are not accepted.": (
 "Ces identifiants ne sont pas acceptés.",
 "Estos datos de acceso no se aceptan.",
 "Diese Anmeldedaten werden nicht akzeptiert."),
"Answers will be sent to": (
 "Les réponses seront envoyées à",
 "Las respuestas se enviarán a",
 "Antworten werden gesendet an"),
"Only continue if this address belongs to the assistant you are connecting yourself. If you did not start this connection, close this page.": (
 "Ne continuez que si cette adresse appartient à l'assistant que vous êtes vous-même en train de connecter. Si vous n'avez pas lancé cette connexion, fermez cette page.",
 "Continúe solo si esta dirección pertenece al asistente que usted mismo está conectando. Si no ha iniciado esta conexión, cierre esta página.",
 "Fahren Sie nur fort, wenn diese Adresse zu dem Assistenten gehört, den Sie selbst gerade verbinden. Wenn Sie diese Verbindung nicht gestartet haben, schließen Sie diese Seite."),
"Sending a file to an assistant": (
 "Envoi d'un fichier à un assistant",
 "Envío de un archivo a un asistente",
 "Senden einer Datei an einen Assistenten"),
"The page where you send a file to an assistant can be reached.": (
 "La page où vous envoyez un fichier à un assistant est accessible.",
 "La página en la que envía un archivo a un asistente es accesible.",
 "Die Seite, auf der Sie einem Assistenten eine Datei senden, ist erreichbar."),
"Too many attempts. Wait 15 minutes, then try again.": (
 "Trop de tentatives. Attendez 15 minutes, puis réessayez.",
 "Demasiados intentos. Espere 15 minutos y vuelva a intentarlo.",
 "Zu viele Versuche. Warten Sie 15 Minuten und versuchen Sie es dann erneut."),
"A new assistant is connected to your shop": (
 "Un nouvel assistant est connecté à votre boutique",
 "Un nuevo asistente está conectado a su tienda",
 "Ein neuer Assistent ist mit Ihrem Shop verbunden"),
"See our stores": (
 "Voir nos magasins",
 "Ver nuestras tiendas",
 "Unsere Geschäfte"),
"Call the store": (
 "Appeler",
 "Llamar",
 "Anrufen"),
"Today: %hours%": (
 "Aujourd'hui : %hours%",
 "Hoy: %hours%",
 "Heute: %hours%"),
"Closed today": (
 "Fermé aujourd'hui",
 "Cerrado hoy",
 "Heute geschlossen"),
"Sections of the module": (
 "Sections du module",
 "Secciones del módulo",
 "Bereiche des Moduls"),
"Announce the server to agents": (
 "Annoncer le serveur aux agents",
 "Anunciar el servidor a los agentes",
 "Server für Agenten ankündigen"),
"Publishes the MCP Server Card and the AI catalog at the root of your domain, and adds to every page of the shop a Link header pointing to them and to your llms.txt. Anyone can read them: they name this module, its version and the address of the server. Off, those addresses answer like a dead link. Connecting still asks for an employee and their approval.": (
 "Publie la carte du serveur MCP et le catalogue AI à la racine de votre domaine, et ajoute à chaque page de la boutique un en-tête Link qui pointe vers eux et vers votre llms.txt. Tout le monde peut les lire : ils nomment ce module, sa version et l'adresse du serveur. Désactivé, ces adresses répondent comme un lien mort. Se connecter demande toujours un employé et son accord.",
 "Publica la tarjeta del servidor MCP y el catálogo AI en la raíz de su dominio, y añade a cada página de la tienda una cabecera Link que apunta a ellos y a su llms.txt. Cualquiera puede leerlos: nombran este módulo, su versión y la dirección del servidor. Desactivado, esas direcciones responden como un enlace muerto. Conectarse sigue requiriendo un empleado y su aprobación.",
 "Veröffentlicht die MCP-Serverkarte und den AI-Katalog im Stammverzeichnis Ihrer Domain und ergänzt jede Seite des Shops um einen Link-Header, der auf sie und auf Ihre llms.txt verweist. Jeder kann sie lesen: Sie nennen dieses Modul, seine Version und die Adresse des Servers. Ausgeschaltet antworten diese Adressen wie ein toter Link. Das Verbinden erfordert weiterhin einen Mitarbeiter und dessen Zustimmung."),
"Consent page": (
 "Page de consentement",
 "Página de consentimiento",
 "Freigabeseite"),
"The page where an employee signs in and approves a new assistant. Turn it on while you connect one, then off again: the assistants already connected keep working, and while it is off a link someone sends you leads nowhere.": (
 "La page où un employé se connecte et autorise un nouvel assistant. Activez-la le temps d'en connecter un, puis désactivez-la : les assistants déjà connectés continuent de fonctionner, et tant qu'elle est désactivée, un lien que quelqu'un vous envoie ne mène nulle part.",
 "La página en la que un empleado inicia sesión y autoriza a un nuevo asistente. Actívela mientras conecta uno y desactívela después: los asistentes ya conectados siguen funcionando y, mientras esté desactivada, un enlace que alguien le envíe no lleva a ninguna parte.",
 "Die Seite, auf der sich ein Mitarbeiter anmeldet und einen neuen Assistenten freigibt. Schalten Sie sie ein, während Sie einen verbinden, und danach wieder aus: Bereits verbundene Assistenten funktionieren weiter, und solange sie aus ist, führt ein Link, den Ihnen jemand schickt, ins Leere."),
"Switched off: no new assistant can be connected, and this address is the shop's \"page not found\". Turn on the consent page in Connected assistants while you connect one. The assistants already connected keep working.": (
 "Désactivée : aucun nouvel assistant ne peut être connecté, et cette adresse affiche la page « introuvable » de la boutique. Activez la page de consentement dans Assistants connectés le temps d'en connecter un. Les assistants déjà connectés continuent de fonctionner.",
 "Desactivada: no se puede conectar ningún asistente nuevo y esta dirección muestra la página «no encontrada» de la tienda. Active la página de consentimiento en Asistentes conectados mientras conecta uno. Los asistentes ya conectados siguen funcionando.",
 "Ausgeschaltet: Es kann kein neuer Assistent verbunden werden, und diese Adresse zeigt die Seite „nicht gefunden“ des Shops. Schalten Sie die Freigabeseite unter Verbundene Assistenten ein, während Sie einen verbinden. Bereits verbundene Assistenten funktionieren weiter."),
"Code by e-mail on the consent page": (
 "Code par e-mail sur la page de consentement",
 "Código por correo electrónico en la página de consentimiento",
 "Code per E-Mail auf der Freigabeseite"),
"After the password, the employee types a code sent to his e-mail address: a stolen password alone then connects nothing. Turn it off on a test shop, where no code is then asked for.": (
 "Après le mot de passe, l'employé saisit un code envoyé à son adresse e-mail : un mot de passe volé ne suffit alors pas à connecter un assistant. Désactivez-le sur une boutique de test : aucun code n'est alors demandé.",
 "Después de la contraseña, el empleado introduce un código enviado a su dirección de correo electrónico: una contraseña robada no basta entonces para conectar un asistente. Desactívelo en una tienda de pruebas: no se pide entonces ningún código.",
 "Nach dem Passwort gibt der Mitarbeiter einen Code ein, der an seine E-Mail-Adresse gesendet wird: Ein gestohlenes Passwort allein genügt dann nicht, um einen Assistenten zu verbinden. Schalten Sie ihn in einem Testshop aus: Dort wird dann kein Code verlangt."),
"Off: the password of an employee is enough to connect an assistant. Turn it on again on a shop open to customers.": (
 "Désactivé : le mot de passe d'un employé suffit pour connecter un assistant. Réactivez-le sur une boutique ouverte aux clients.",
 "Desactivado: la contraseña de un empleado basta para conectar un asistente. Vuelva a activarlo en una tienda abierta a los clientes.",
 "Aus: Das Passwort eines Mitarbeiters genügt, um einen Assistenten zu verbinden. Schalten Sie ihn in einem Shop, der für Kunden geöffnet ist, wieder ein."),
"Your code to connect an assistant": (
 "Votre code pour connecter un assistant",
 "Su código para conectar un asistente",
 "Ihr Code zum Verbinden eines Assistenten"),
"You receive this e-mail because you ticked Newsletter in your account at {shop_name}.": (
 "Vous recevez cet e-mail car vous avez coché Newsletter dans votre compte chez {shop_name}.",
 "Recibe este correo electrónico porque marcó Boletín de noticias en su cuenta de {shop_name}.",
 "Sie erhalten diese E-Mail, weil Sie in Ihrem Konto bei {shop_name} Newsletter angekreuzt haben."),
"Put a picture on the shop for the marketing e-mails": (
 "Mettre une image sur la boutique pour les e-mails marketing",
 "Poner una imagen en la tienda para los correos de marketing",
 "Ein Bild für die Marketing-E-Mails im Shop ablegen"),
"List the customers a marketing e-mail can go to": (
 "Lister les clients à qui un e-mail marketing peut être envoyé",
 "Listar los clientes a los que puede enviarse un correo de marketing",
 "Kunden auflisten, an die eine Marketing-E-Mail gehen kann"),
"List the orders to follow up after delivery": (
 "Lister les commandes à relancer après la livraison",
 "Listar los pedidos que seguir tras la entrega",
 "Bestellungen auflisten, denen nach der Lieferung nachgegangen wird"),
"List the wished products on promotion": (
 "Lister les produits des listes d'envies en promotion",
 "Listar los productos de las listas de deseos en promoción",
 "Reduzierte Artikel der Wunschlisten auflisten"),
"Read the results of the marketing e-mails": (
 "Lire les résultats des e-mails marketing",
 "Leer los resultados de los correos de marketing",
 "Die Ergebnisse der Marketing-E-Mails lesen"),
"Send a marketing e-mail to a customer": (
 "Envoyer un e-mail marketing à un client",
 "Enviar un correo de marketing a un cliente",
 "Eine Marketing-E-Mail an einen Kunden senden"),
"Hello! How can I help you?": (
 "Bonjour ! Comment puis-je vous aider ?",
 "¡Hola! ¿En qué puedo ayudarle?",
 "Hallo! Wie kann ich Ihnen helfen?"),
"Ask me about our products, the delivery or your order.": (
 "Posez-moi vos questions sur nos produits, la livraison ou votre commande.",
 "Pregúnteme sobre nuestros productos, la entrega o su pedido.",
 "Fragen Sie mich zu unseren Produkten, zur Lieferung oder zu Ihrer Bestellung."),
"Where is my order?": (
 "Où est ma commande ?",
 "¿Dónde está mi pedido?",
 "Wo ist meine Bestellung?"),
"What are the delivery times?": (
 "Quels sont les délais de livraison ?",
 "¿Cuáles son los plazos de entrega?",
 "Wie lange dauert die Lieferung?"),
"How do I return a product?": (
 "Comment retourner un produit ?",
 "¿Cómo devuelvo un producto?",
 "Wie sende ich ein Produkt zurück?"),
"%name% is writing...": (
 "%name% écrit...",
 "%name% está escribiendo...",
 "%name% schreibt..."),
"Answers are written by an automatic assistant.": (
 "Les réponses sont rédigées par un assistant automatique.",
 "Las respuestas las redacta un asistente automático.",
 "Die Antworten werden von einem automatischen Assistenten verfasst."),
"This icon cannot be used: a JPEG, PNG, GIF or WebP picture of 512 KB at most. The chatbot keeps the one it had.": (
 "Cette icône ne peut pas être utilisée : une image JPEG, PNG, GIF ou WebP de 512 Ko au plus. Le chatbot garde celle qu'il avait.",
 "Este icono no se puede usar: una imagen JPEG, PNG, GIF o WebP de 512 KB como máximo. El chatbot conserva el que tenía.",
 "Dieses Symbol kann nicht verwendet werden: ein JPEG-, PNG-, GIF- oder WebP-Bild von höchstens 512 KB. Der Chatbot behält das bisherige."),
"A value of the look of the chat could not be used and was put right.": (
 "Une valeur de l'apparence du chat n'a pas pu être utilisée et a été corrigée.",
 "Un valor de la apariencia del chat no se pudo usar y se ha corregido.",
 "Ein Wert des Aussehens des Chats konnte nicht verwendet werden und wurde korrigiert."),
"Window": (
 "Fenêtre",
 "Ventana",
 "Fenster"),
"Tab": (
 "Onglet",
 "Pestaña",
 "Reiter"),
"Pill": (
 "Pastille",
 "Pastilla",
 "Pille"),
"A card above a round button.": (
 "Une carte au-dessus d'un bouton rond.",
 "Una tarjeta sobre un botón redondo.",
 "Eine Karte über einem runden Button."),
"A tab on the edge of the screen that unfolds.": (
 "Un onglet au bord de l'écran, qui se déplie.",
 "Una pestaña en el borde de la pantalla, que se despliega.",
 "Ein Reiter am Bildschirmrand, der sich aufklappt."),
"A light card under a button with words.": (
 "Une carte claire sous un bouton avec du texte.",
 "Una tarjeta clara bajo un botón con texto.",
 "Eine helle Karte unter einem Button mit Text."),
"Appearance": (
 "Apparence",
 "Apariencia",
 "Aussehen"),
"How the chat looks on your shop, whatever its theme. The three models behave the same and each keeps its own colour, side and words: try one, come back to another.": (
 "L'aspect du chat sur votre boutique, quel que soit son thème. Les trois modèles se comportent de la même façon et chacun garde sa couleur, son côté et son texte : essayez-en un, revenez à un autre.",
 "El aspecto del chat en su tienda, sea cual sea su tema. Los tres modelos se comportan igual y cada uno conserva su color, su lado y su texto: pruebe uno, vuelva a otro.",
 "Das Aussehen des Chats in Ihrem Shop, unabhängig vom Theme. Die drei Modelle verhalten sich gleich und jedes behält seine Farbe, seine Seite und seinen Text: Probieren Sie eines aus, kehren Sie zu einem anderen zurück."),
"In use": (
 "Actif",
 "En uso",
 "Aktiv"),
"Apply": (
 "Appliquer",
 "Aplicar",
 "Anwenden"),
"Look of the model %model%": (
 "Aspect du modèle %model%",
 "Aspecto del modelo %model%",
 "Aussehen des Modells %model%"),
"Written once per language, each already holding the words of the module. Empty: those words again.": (
 "À écrire une fois par langue, chacune contenant déjà le texte du module. Vide : ce texte de nouveau.",
 "Se escribe una vez por idioma, cada uno con el texto del módulo ya puesto. Vacío: ese texto de nuevo.",
 "Einmal pro Sprache zu schreiben, jede enthält bereits den Text des Moduls. Leer: wieder dieser Text."),
"Title and sentence": (
 "Titre et phrase",
 "Título y frase",
 "Titel und Satz"),
"Messages and privacy": (
 "Messages et confidentialité",
 "Mensajes y privacidad",
 "Nachrichten und Datenschutz"),
"No file chosen": (
 "Aucun fichier choisi",
 "Ningún archivo elegido",
 "Keine Datei ausgewählt"),
"Browse": (
 "Parcourir",
 "Examinar",
 "Durchsuchen"),
"%model% is now the model of the chat on your shop.": (
 "%model% est maintenant le modèle du chat sur votre boutique.",
 "%model% es ahora el modelo del chat en su tienda.",
 "%model% ist jetzt das Modell des Chats in Ihrem Shop."),
"This model does not exist: the chat keeps the first one.": (
 "Ce modèle n'existe pas : le chat garde le premier.",
 "Este modelo no existe: el chat conserva el primero.",
 "Dieses Modell existiert nicht: Der Chat behält das erste."),
"The look of the model is saved.": (
 "L'aspect du modèle est enregistré.",
 "El aspecto del modelo se ha guardado.",
 "Das Aussehen des Modells wurde gespeichert."),
"Customers": (
 "Clients",
 "Clientes",
 "Kunden"),
"Who gets the chat, by customer group. A customer is counted in his default group, a visitor who is not signed in in the group of visitors. A group without a limit of its own follows Tokens per customer of the block Limits.": (
 "Qui a le chat, par groupe de clients. Un client est compté dans son groupe par défaut, un visiteur non connecté dans le groupe des visiteurs. Un groupe sans limite propre suit Tokens par client du bloc Limites.",
 "Quién tiene el chat, por grupo de clientes. Un cliente cuenta en su grupo predeterminado, un visitante sin iniciar sesión en el grupo de visitantes. Un grupo sin límite propio sigue Tokens por cliente del bloque Límites.",
 "Wer den Chat bekommt, nach Kundengruppe. Ein Kunde zählt zu seiner Standardgruppe, ein nicht angemeldeter Besucher zur Gruppe der Besucher. Eine Gruppe ohne eigenes Limit folgt Tokens pro Kunde im Block Limits."),
"Customer group": (
 "Groupe de clients",
 "Grupo de clientes",
 "Kundengruppe"),
"No limit": (
 "Aucune limite",
 "Sin límite",
 "Kein Limit"),
"The limit of the page": (
 "La limite de la page",
 "El límite de la página",
 "Das Limit der Seite"),
"On No, the customers of this group see no chat on the shop and cannot write to it.": (
 "Sur Non, les clients de ce groupe ne voient pas le chat sur la boutique et ne peuvent pas y écrire.",
 "En No, los clientes de este grupo no ven el chat en la tienda y no pueden escribir en él.",
 "Bei Nein sehen die Kunden dieser Gruppe keinen Chat im Shop und können nicht darin schreiben."),
"Empty: the limit of the block Limits. 0: no limit for this group.": (
 "Vide : la limite du bloc Limites. 0 : aucune limite pour ce groupe.",
 "Vacío: el límite del bloque Límites. 0: sin límite para este grupo.",
 "Leer: das Limit des Blocks Limits. 0: kein Limit für diese Gruppe."),
"Hello %firstname%! How can I help you?": (
 "Bonjour %firstname% ! Comment puis-je vous aider ?",
 "¡Hola %firstname%! ¿En qué puedo ayudarle?",
 "Hallo %firstname%! Wie kann ich Ihnen helfen?"),
"Title for a signed-in customer": (
 "Titre pour un client connecté",
 "Título para un cliente conectado",
 "Titel für einen angemeldeten Kunden"),
"What a signed-in customer reads as title when the chat opens. Write %marker% where his first name goes. Empty: the words of the module, with his first name, in his language.": (
 "Ce qu'un client connecté lit comme titre à l'ouverture du chat. Écrivez %marker% à l'endroit de son prénom. Vide : le texte du module, avec son prénom, dans sa langue.",
 "Lo que un cliente conectado lee como título al abrir el chat. Escriba %marker% donde va su nombre. Vacío: el texto del módulo, con su nombre, en su idioma.",
 "Was ein angemeldeter Kunde beim Öffnen des Chats als Titel liest. Schreiben Sie %marker% an die Stelle seines Vornamens. Leer: der Text des Moduls mit seinem Vornamen in seiner Sprache."),
"Birthday message": (
 "Message d'anniversaire",
 "Mensaje de cumpleaños",
 "Geburtstagsnachricht"),
"Shown under the title on the day of his birthday, to a signed-in customer who gave his date of birth. Write %marker% where his first name goes. Empty: no message that day.": (
 "Affiché sous le titre le jour de son anniversaire, à un client connecté qui a donné sa date de naissance. Écrivez %marker% à l'endroit de son prénom. Vide : aucun message ce jour-là.",
 "Se muestra bajo el título el día de su cumpleaños, a un cliente conectado que indicó su fecha de nacimiento. Escriba %marker% donde va su nombre. Vacío: ningún mensaje ese día.",
 "Wird am Tag seines Geburtstags unter dem Titel angezeigt, für einen angemeldeten Kunden, der sein Geburtsdatum angegeben hat. Schreiben Sie %marker% an die Stelle seines Vornamens. Leer: keine Nachricht an diesem Tag."),
"Search the catalogue and show products": (
 "Chercher dans le catalogue et montrer des produits",
 "Buscar en el catálogo y mostrar productos",
 "Im Katalog suchen und Produkte zeigen"),
"This is an example of answer, to show how your chat looks. On your shop, the chatbot answers from your pages and your catalogue.": (
 "Ceci est un exemple de réponse, pour montrer l'aspect de votre chat. Sur votre boutique, le chatbot répond à partir de vos pages et de votre catalogue.",
 "Este es un ejemplo de respuesta, para mostrar el aspecto de su chat. En su tienda, el chatbot responde a partir de sus páginas y de su catálogo.",
 "Dies ist eine Beispielantwort, die zeigt, wie Ihr Chat aussieht. In Ihrem Shop antwortet der Chatbot anhand Ihrer Seiten und Ihres Katalogs."),
"Not sent.": (
 "Non envoyé.",
 "No enviado.",
 "Nicht gesendet."),
"No answer.": (
 "Pas de réponse.",
 "Sin respuesta.",
 "Keine Antwort."),
"Create my account": (
 "Créer mon compte",
 "Crear mi cuenta",
 "Mein Konto erstellen"),
"Follow my order": (
 "Suivre ma commande",
 "Seguir mi pedido",
 "Meine Bestellung verfolgen"),
"See my cart": (
 "Voir mon panier",
 "Ver mi carrito",
 "Meinen Warenkorb ansehen"),
"Read the orders of a signed-in customer": (
 "Lire les commandes d'un client connecté",
 "Leer los pedidos de un cliente conectado",
 "Die Bestellungen eines angemeldeten Kunden lesen"),
"A customer who is signed in can ask where his order is: the chatbot reads his own orders, never those of somebody else, and changes none. Their state, their products and their parcel are then sent to the provider of your assistant, as what he writes is. A visitor is sent to the sign-in page.": (
 "Un client connecté peut demander où en est sa commande : le chatbot lit ses propres commandes, jamais celles de quelqu'un d'autre, et n'en modifie aucune. Leur état, leurs produits et leur colis sont alors envoyés au fournisseur de votre assistant, comme ce qu'il écrit. Un visiteur est renvoyé vers la page de connexion.",
 "Un cliente conectado puede preguntar dónde está su pedido: el chatbot lee sus propios pedidos, nunca los de otra persona, y no modifica ninguno. Su estado, sus productos y su paquete se envían entonces al proveedor de su asistente, igual que lo que él escribe. A un visitante se le envía a la página de inicio de sesión.",
 "Ein angemeldeter Kunde kann fragen, wo seine Bestellung ist: Der Chatbot liest seine eigenen Bestellungen, nie die einer anderen Person, und ändert keine. Ihr Status, ihre Produkte und ihr Paket werden dann an den Anbieter Ihres Assistenten gesendet, wie das, was er schreibt. Ein Besucher wird zur Anmeldeseite geschickt."),
"From %price%": (
 "Dès %price%",
 "Desde %price%",
 "Ab %price%"),
"Add to cart": (
 "Ajouter au panier",
 "Añadir al carrito",
 "In den Warenkorb"),
"Order": (
 "Commander",
 "Pedir",
 "Bestellen"),
"View product": (
 "Voir le produit",
 "Ver el producto",
 "Produkt ansehen"),
"Ask about it": (
 "Poser une question",
 "Hacer una pregunta",
 "Frage stellen"),
"Tell me when it is back": (
 "Me prévenir du retour",
 "Avisarme cuando vuelva",
 "Bei Verfügbarkeit melden"),
"Tell me more about %name%.": (
 "Dites-m'en plus sur %name%.",
 "Cuénteme más sobre %name%.",
 "Erzählen Sie mir mehr über %name%."),
"Buttons of a product card": (
 "Boutons d'une fiche produit",
 "Botones de una ficha de producto",
 "Schaltflächen einer Produktkarte"),
"The buttons under each product the chatbot shows, in the order of this list. A button that would do nothing for a product, such as Add to cart for one out of stock, is left out of its card.": (
 "Les boutons sous chaque produit que le chatbot montre, dans l'ordre de cette liste. Un bouton qui ne ferait rien pour un produit, comme Ajouter au panier pour un produit en rupture, n'apparaît pas sur sa fiche.",
 "Los botones bajo cada producto que muestra el chatbot, en el orden de esta lista. Un botón que no haría nada para un producto, como Añadir al carrito para uno agotado, no aparece en su ficha.",
 "Die Schaltflächen unter jedem Produkt, das der Chatbot zeigt, in der Reihenfolge dieser Liste. Eine Schaltfläche, die bei einem Produkt nichts bewirken würde, etwa In den Warenkorb bei einem ausverkauften, fehlt auf seiner Karte."),
"Choose the version on the card": (
 "Choisir la déclinaison sur la fiche",
 "Elegir la combinación en la ficha",
 "Variante auf der Karte wählen"),
"For a product that comes in several sizes, colours or other versions. On Yes, the customer chooses on the card, and its price, its picture and its buttons follow; nothing is chosen for him. On No, or beyond 20 versions, the card opens the page of the product instead.": (
 "Pour un produit qui existe en plusieurs tailles, couleurs ou autres déclinaisons. Sur Oui, le client choisit sur la fiche : le prix, la photo et les boutons suivent, et rien n'est choisi à sa place. Sur Non, ou au-delà de 20 déclinaisons, la fiche ouvre la page du produit.",
 "Para un producto con varias tallas, colores u otras combinaciones. En Sí, el cliente elige en la ficha: el precio, la foto y los botones lo siguen, y nada se elige por él. En No, o con más de 20 combinaciones, la ficha abre la página del producto.",
 "Für einen Artikel in mehreren Größen, Farben oder anderen Varianten. Bei Ja wählt der Kunde auf der Karte: Preis, Bild und Schaltflächen folgen, und nichts wird für ihn gewählt. Bei Nein oder ab mehr als 20 Varianten öffnet die Karte die Artikelseite."),
"Choose yours to order it.": (
 "Choisissez la vôtre pour commander.",
 "Elija la suya para pedirla.",
 "Wählen Sie Ihre Variante, um zu bestellen."),
"Out of stock": (
 "En rupture de stock",
 "Agotado",
 "Nicht auf Lager"),
"Please fill in this field.": (
 "Veuillez remplir ce champ.",
 "Rellene este campo.",
 "Bitte füllen Sie dieses Feld aus."),
"This text is too long.": (
 "Ce texte est trop long.",
 "Este texto es demasiado largo.",
 "Dieser Text ist zu lang."),
"This text holds a sign the shop does not accept.": (
 "Ce texte contient un signe que la boutique n'accepte pas.",
 "Este texto contiene un signo que la tienda no acepta.",
 "Dieser Text enthält ein Zeichen, das der Shop nicht annimmt."),
"This picture is not accepted: try another one, or a smaller one.": (
 "Cette image n'est pas acceptée : essayez-en une autre, ou une plus petite.",
 "Esta imagen no se acepta: pruebe con otra o con una más pequeña.",
 "Dieses Bild wird nicht angenommen: Versuchen Sie ein anderes oder ein kleineres."),
"This value is not valid.": (
 "Cette valeur n'est pas valide.",
 "Este valor no es válido.",
 "Dieser Wert ist ungültig."),
"Sent.": (
 "Envoyé.",
 "Enviado.",
 "Gesendet."),
"A card then only opens the product.": (
 "Une fiche ouvre alors seulement le produit.",
 "Una ficha entonces solo abre el producto.",
 "Eine Karte öffnet dann nur das Produkt."),
"Move up": (
 "Monter",
 "Subir",
 "Nach oben"),
"Move down": (
 "Descendre",
 "Bajar",
 "Nach unten"),
"Example product": (
 "Produit d'exemple",
 "Producto de ejemplo",
 "Beispielprodukt"),
"Read the cart and change it when the customer asks": (
 "Lire le panier et le modifier quand le client le demande",
 "Leer el carrito y modificarlo cuando el cliente lo pida",
 "Den Warenkorb lesen und ändern, wenn der Kunde darum bittet"),
"Colour": (
 "Couleur",
 "Color",
 "Farbe"),
"The colour of the button, of the messages of the customer and of the links. The words on it turn white or dark by themselves.": (
 "La couleur du bouton, des messages du client et des liens. Le texte posé dessus passe en blanc ou en foncé tout seul.",
 "El color del botón, de los mensajes del cliente y de los enlaces. El texto sobre él pasa a blanco u oscuro por sí solo.",
 "Die Farbe des Buttons, der Nachrichten des Kunden und der Links. Der Text darauf wird von selbst weiß oder dunkel."),
"Side of the screen": (
 "Côté de l'écran",
 "Lado de la pantalla",
 "Seite des Bildschirms"),
"Right": (
 "À droite",
 "A la derecha",
 "Rechts"),
"Left": (
 "À gauche",
 "A la izquierda",
 "Links"),
"Icon": (
 "Icône",
 "Icono",
 "Symbol"),
"The picture on the button and beside each answer. Pick a drawing or the logo of the assistant that answers, or send your own: a JPEG, PNG, GIF or WebP picture of 512 KB at most, square for the best result. Yours is shown while you keep it.": (
 "L'image du bouton et à côté de chaque réponse. Choisissez un dessin ou le logo de l'assistant qui répond, ou envoyez la vôtre : une image JPEG, PNG, GIF ou WebP de 512 Ko au plus, carrée de préférence. La vôtre est affichée tant que vous la gardez.",
 "La imagen del botón y junto a cada respuesta. Elija un dibujo o el logotipo del asistente que responde, o envíe la suya: una imagen JPEG, PNG, GIF o WebP de 512 KB como máximo, cuadrada preferiblemente. La suya se muestra mientras la conserve.",
 "Das Bild auf dem Button und neben jeder Antwort. Wählen Sie eine Zeichnung oder das Logo des Assistenten, der antwortet, oder senden Sie Ihr eigenes: ein JPEG-, PNG-, GIF- oder WebP-Bild von höchstens 512 KB, am besten quadratisch. Ihres wird angezeigt, solange Sie es behalten."),
"Your picture, shown instead of the one chosen above.": (
 "Votre image, affichée à la place de celle choisie ci-dessus.",
 "Su imagen, mostrada en lugar de la elegida arriba.",
 "Ihr Bild, das anstelle des oben gewählten angezeigt wird."),
"Robot": (
 "Robot",
 "Robot",
 "Roboter"),
"Adviser": (
 "Conseiller",
 "Asesor",
 "Berater"),
"Circle of dots": (
 "Cercle de points",
 "Círculo de puntos",
 "Kreis aus Punkten"),
"Speech bubble": (
 "Bulle de dialogue",
 "Bocadillo de diálogo",
 "Sprechblase"),
"Remove this icon": (
 "Retirer cette icône",
 "Quitar este icono",
 "Dieses Symbol entfernen"),
"Words of the button": (
 "Texte du bouton",
 "Texto del botón",
 "Text des Buttons"),
"Welcome": (
 "Accueil",
 "Bienvenida",
 "Begrüßung"),
"What a customer reads when the chat opens, before the first message: a title, then a sentence. Written once per language, each already holding the words of the module. Empty: those words again.": (
 "Ce que lit un client à l'ouverture du chat, avant le premier message : un titre, puis une phrase. À écrire une fois par langue, chacune contenant déjà le texte du module. Vide : ce texte de nouveau.",
 "Lo que lee un cliente al abrir el chat, antes del primer mensaje: un título y una frase. Se escribe una vez por idioma, cada uno con el texto del módulo ya puesto. Vacío: ese texto de nuevo.",
 "Was ein Kunde beim Öffnen des Chats vor der ersten Nachricht liest: ein Titel, dann ein Satz. Einmal pro Sprache zu schreiben, jede enthält bereits den Text des Moduls. Leer: wieder dieser Text."),
"Questions to start from": (
 "Questions pour commencer",
 "Preguntas para empezar",
 "Fragen zum Einstieg"),
"The questions a customer can pick when the chat opens, one per line, four at most. Empty: the questions of the module, in the language of the visitor.": (
 "Les questions qu'un client peut choisir à l'ouverture du chat, une par ligne, quatre au plus. Vide : les questions du module, dans la langue du visiteur.",
 "Las preguntas que un cliente puede elegir al abrir el chat, una por línea, cuatro como máximo. Vacío: las preguntas del módulo, en el idioma del visitante.",
 "Die Fragen, die ein Kunde beim Öffnen des Chats wählen kann, eine pro Zeile, höchstens vier. Leer: die Fragen des Moduls in der Sprache des Besuchers."),
"Unsubscribe": (
 "Se désabonner",
 "Darse de baja",
 "Abmelden"),
"Stop receiving the news and offers of %shop% by e-mail?": (
 "Ne plus recevoir les nouveautés et les offres de %shop% par e-mail ?",
 "¿Dejar de recibir las novedades y las ofertas de %shop% por correo?",
 "Keine Neuigkeiten und Angebote von %shop% mehr per E-Mail erhalten?"),
"You are unsubscribed": (
 "Vous êtes désabonné",
 "Se ha dado de baja",
 "Sie sind abgemeldet"),
"You will no longer receive the news and offers of %shop% by e-mail. The messages about your orders still reach you.": (
 "Vous ne recevrez plus les nouveautés et les offres de %shop% par e-mail. Les messages concernant vos commandes continuent de vous parvenir.",
 "Ya no recibirá las novedades y las ofertas de %shop% por correo. Los mensajes sobre sus pedidos le seguirán llegando.",
 "Sie erhalten keine Neuigkeiten und Angebote von %shop% mehr per E-Mail. Die Nachrichten zu Ihren Bestellungen erreichen Sie weiterhin."),
"Check your e-mail": (
 "Vérifiez votre e-mail",
 "Revise su correo",
 "Prüfen Sie Ihre E-Mails"),
"Enter the 6-digit code sent to": (
 "Saisissez le code à 6 chiffres envoyé à",
 "Introduzca el código de 6 cifras enviado a",
 "Geben Sie den 6-stelligen Code ein, der gesendet wurde an"),
"Verification code": (
 "Code de vérification",
 "Código de verificación",
 "Bestätigungscode"),
"Digit": (
 "Chiffre",
 "Cifra",
 "Ziffer"),
"Verify": (
 "Valider",
 "Validar",
 "Bestätigen"),
"The code works for %minutes% minutes and only once.": (
 "Le code est valable %minutes% minutes et ne sert qu'une seule fois.",
 "El código es válido durante %minutes% minutos y solo sirve una vez.",
 "Der Code gilt %minutes% Minuten und nur ein einziges Mal."),
"This code is not right.": (
 "Ce code n'est pas le bon.",
 "Este código no es correcto.",
 "Dieser Code ist nicht richtig."),
"This code no longer works. Ask for a new one.": (
 "Ce code ne fonctionne plus. Demandez-en un nouveau.",
 "Este código ya no funciona. Pida uno nuevo.",
 "Dieser Code funktioniert nicht mehr. Fordern Sie einen neuen an."),
"This is the last code: no other will be sent.": (
 "C'est le dernier code : aucun autre ne sera envoyé.",
 "Es el último código: no se enviará ningún otro.",
 "Das ist der letzte Code: Es wird kein weiterer gesendet."),
"Send a new code": (
 "Renvoyer un code",
 "Enviar un código nuevo",
 "Neuen Code senden"),
"Send a new code in %time%": (
 "Renvoyer un code dans %time%",
 "Enviar un código nuevo en %time%",
 "Neuen Code senden in %time%"),
"Every code of this connection has been used up. It is closed: start it again from your assistant.": (
 "Tous les codes de cette connexion ont été utilisés. Elle est fermée : recommencez depuis votre assistant.",
 "Se han agotado todos los códigos de esta conexión. Está cerrada: vuelva a empezar desde su asistente.",
 "Alle Codes dieser Verbindung sind aufgebraucht. Sie ist geschlossen: Starten Sie sie erneut über Ihren Assistenten."),
"Connect an assistant": (
 "Connecter un assistant",
 "Conectar un asistente",
 "Einen Assistenten verbinden"),
"Identified by the description it publishes at that address": (
 "Identifiée par la description qu'elle publie à cette adresse",
 "Identificada por la descripción que publica en esa dirección",
 "Identifiziert durch die Beschreibung, die sie unter dieser Adresse veröffentlicht"),
"Registered by hand in the module settings": (
 "Enregistrée à la main dans les réglages du module",
 "Registrada a mano en los ajustes del módulo",
 "Von Hand in den Moduleinstellungen eingetragen"),
"Registered itself automatically": (
 "Enregistrée automatiquement par elle-même",
 "Registrada automáticamente por sí misma",
 "Hat sich selbst automatisch registriert"),
"This shop is not accepting connections from assistants right now.": (
 "Cette boutique n'accepte pas de connexion d'assistant pour le moment.",
 "Esta tienda no acepta conexiones de asistentes en este momento.",
 "Dieser Shop nimmt derzeit keine Verbindungen von Assistenten an."),
"This connection request is not valid, so nothing was sent back to the application that made it.": (
 "Cette demande de connexion n'est pas valide : rien n'a été renvoyé à l'application qui l'a émise.",
 "Esta solicitud de conexión no es válida, por lo que no se ha devuelto nada a la aplicación que la hizo.",
 "Diese Verbindungsanfrage ist ungültig, daher wurde nichts an die anfragende Anwendung zurückgesendet."),
"Connect to this shop, see the list of available tools, and read your account details and the shop configuration": (
 "Se connecter à cette boutique, voir la liste des outils disponibles, et lire les informations de votre compte ainsi que la configuration de la boutique",
 "Conectarse a esta tienda, ver la lista de herramientas disponibles y leer los datos de su cuenta y la configuración de la tienda",
 "Sich mit diesem Shop verbinden, die Liste der verfügbaren Werkzeuge sehen und die Daten Ihres Kontos sowie die Shop-Konfiguration lesen"),
"Read the orders of this shop, and who placed them": (
 "Lire les commandes de cette boutique, et savoir qui les a passées",
 "Leer los pedidos de esta tienda y saber quién los realizó",
 "Die Bestellungen dieses Shops lesen und sehen, wer sie aufgegeben hat"),
"Change the orders of this shop, which can email your customers": (
 "Modifier les commandes de cette boutique, ce qui peut envoyer des e-mails à vos clients",
 "Modificar los pedidos de esta tienda, lo que puede enviar correos electrónicos a sus clientes",
 "Die Bestellungen dieses Shops ändern, wodurch E-Mails an Ihre Kunden gesendet werden können"),
"Read the catalogue of this shop: products, prices and categories": (
 "Lire le catalogue de cette boutique : produits, prix et catégories",
 "Leer el catálogo de esta tienda: productos, precios y categorías",
 "Den Katalog dieses Shops lesen: Produkte, Preise und Kategorien"),
"Change the catalogue of this shop: create, edit and delete products, create and edit categories, create and edit brands, create, edit and delete their addresses, create and edit suppliers, create and edit attribute groups, create and edit attribute values, create and edit features and their values, change prices and stock": (
 "Modifier le catalogue de cette boutique : créer, modifier et supprimer les produits, créer et modifier les catégories, créer et modifier les marques, créer, modifier et supprimer leurs adresses, créer et modifier les fournisseurs, créer et modifier les groupes d'attributs, créer et modifier les valeurs d'attributs, créer et modifier les caractéristiques et leurs valeurs, modifier les prix et le stock",
 "Modificar el catálogo de esta tienda: crear, editar y eliminar productos, crear y editar categorías, crear y editar marcas, crear, editar y eliminar sus direcciones, crear y editar proveedores, crear y editar grupos de atributos, crear y editar valores de atributos, crear y editar características y sus valores, cambiar precios y stock",
 "Den Katalog dieses Shops ändern: Produkte anlegen, bearbeiten und löschen, Kategorien anlegen und bearbeiten, Marken anlegen und bearbeiten, ihre Adressen anlegen, bearbeiten und löschen, Lieferanten anlegen und bearbeiten, Attributgruppen anlegen und bearbeiten, Attributwerte anlegen und bearbeiten, Merkmale und ihre Werte anlegen und bearbeiten, Preise und Bestand ändern"),
"Read the stock of this shop: quantities of products and combinations": (
 "Lire le stock de cette boutique : quantités des produits et des déclinaisons",
 "Leer el stock de esta tienda: cantidades de los productos y de las combinaciones",
 "Den Bestand dieses Shops lesen: Mengen der Produkte und Kombinationen"),
"Change the stock of this shop: set the quantities of products and combinations, recorded as stock movements": (
 "Modifier le stock de cette boutique : régler les quantités des produits et des déclinaisons, enregistrées comme mouvements de stock",
 "Modificar el stock de esta tienda: ajustar las cantidades de los productos y de las combinaciones, registradas como movimientos de stock",
 "Den Bestand dieses Shops ändern: Mengen der Produkte und Kombinationen festlegen, als Lagerbewegungen erfasst"),
"Read the customers of this shop: names, email addresses, groups and what they spent": (
 "Lire les clients de cette boutique : noms, adresses e-mail, groupes et montant de leurs achats",
 "Leer los clientes de esta tienda: nombres, direcciones de correo electrónico, grupos y lo que han gastado",
 "Die Kunden dieses Shops lesen: Namen, E-Mail-Adressen, Gruppen und ihre Umsätze"),
"Outgoing HTTP requests": (
 "Requêtes HTTP sortantes",
 "Peticiones HTTP salientes",
 "Ausgehende HTTP-Anfragen"),
"The cURL extension is available.": (
 "L'extension cURL est disponible.",
 "La extensión cURL está disponible.",
 "Die cURL-Erweiterung ist verfügbar."),
"The cURL extension is missing. The module cannot read the metadata document published by a client, so no assistant can connect.": (
 "L'extension cURL est absente. Le module ne peut pas lire le document de description publié par une application, donc aucun assistant ne peut se connecter.",
 "Falta la extensión cURL. El módulo no puede leer el documento de descripción publicado por una aplicación, así que ningún asistente puede conectarse.",
 "Die cURL-Erweiterung fehlt. Das Modul kann das von einer Anwendung veröffentlichte Beschreibungsdokument nicht lesen, daher kann sich kein Assistent verbinden."),
"Friendly URLs": (
 "URL simplifiées",
 "URL amigables",
 "Suchmaschinenfreundliche URLs"),
"Friendly URLs are enabled.": (
 "Les URL simplifiées sont activées.",
 "Las URL amigables están activadas.",
 "Suchmaschinenfreundliche URLs sind aktiviert."),
"Friendly URLs are disabled. PrestaShop then routes nothing outside index.php, so the discovery documents cannot be reached and no assistant can connect. Enable them in Shop parameters, Traffic and SEO.": (
 "Les URL simplifiées sont désactivées. PrestaShop ne route alors rien en dehors d'index.php : les documents de découverte sont injoignables et aucun assistant ne peut se connecter. Activez-les dans Paramètres de la boutique, Trafic et SEO.",
 "Las URL amigables están desactivadas. PrestaShop no enruta entonces nada fuera de index.php: los documentos de descubrimiento no son accesibles y ningún asistente puede conectarse. Actívelas en Parámetros de la tienda, Tráfico y SEO.",
 "Suchmaschinenfreundliche URLs sind deaktiviert. PrestaShop leitet dann nichts außerhalb von index.php weiter: Die Discovery-Dokumente sind nicht erreichbar und kein Assistent kann sich verbinden. Aktivieren Sie sie unter Shop-Parameter, Traffic und SEO."),
"Shop location": (
 "Emplacement de la boutique",
 "Ubicación de la tienda",
 "Speicherort des Shops"),
"This shop is installed in a subdirectory. The authorization server document has to sit at the root of the domain, which is outside the shop, so PrestaShop cannot serve it. Moving the shop to the root of a domain or a subdomain is the only way around it.": (
 "Cette boutique est installée dans un sous-répertoire. Le document du serveur d'autorisation doit se trouver à la racine du domaine, donc en dehors de la boutique : PrestaShop ne peut pas le servir. Déplacer la boutique à la racine d'un domaine ou d'un sous-domaine est la seule solution.",
 "Esta tienda está instalada en un subdirectorio. El documento del servidor de autorización debe estar en la raíz del dominio, es decir, fuera de la tienda, por lo que PrestaShop no puede servirlo. Mover la tienda a la raíz de un dominio o subdominio es la única solución.",
 "Dieser Shop ist in einem Unterverzeichnis installiert. Das Dokument des Autorisierungsservers muss im Stammverzeichnis der Domain liegen, also außerhalb des Shops, sodass PrestaShop es nicht ausliefern kann. Der Shop muss dafür in das Stammverzeichnis einer Domain oder Subdomain umziehen."),
"The shop sits at the root of its domain.": (
 "La boutique se trouve à la racine de son domaine.",
 "La tienda está en la raíz de su dominio.",
 "Der Shop liegt im Stammverzeichnis seiner Domain."),
"HTTPS certificate": (
 "Certificat HTTPS",
 "Certificado HTTPS",
 "HTTPS-Zertifikat"),
"The certificate is valid.": (
 "Le certificat est valide.",
 "El certificado es válido.",
 "Das Zertifikat ist gültig."),
"This shop runs on a local address, which assistants cannot reach. To test it, give it a public HTTPS address with a tunnel such as cloudflared or ngrok, and set the shop domain to it.": (
 "Cette boutique tourne sur une adresse locale, que les assistants ne peuvent pas joindre. Pour la tester, donnez-lui une adresse HTTPS publique avec un tunnel comme cloudflared ou ngrok, et réglez le domaine de la boutique sur cette adresse.",
 "Esta tienda funciona en una dirección local, que los asistentes no pueden alcanzar. Para probarla, dele una dirección HTTPS pública con un túnel como cloudflared o ngrok, y configure el dominio de la tienda con ella.",
 "Dieser Shop läuft unter einer lokalen Adresse, die Assistenten nicht erreichen können. Um ihn zu testen, geben Sie ihm mit einem Tunnel wie cloudflared oder ngrok eine öffentliche HTTPS-Adresse und stellen Sie die Shop-Domain darauf ein."),
"The certificate is refused: %reason%. Assistants only connect to a shop whose certificate is valid. Install or renew it from your hosting panel.": (
 "Le certificat est refusé : %reason%. Les assistants ne se connectent qu'à une boutique dont le certificat est valide. Installez-le ou renouvelez-le depuis le panneau de votre hébergeur.",
 "El certificado es rechazado: %reason%. Los asistentes solo se conectan a una tienda cuyo certificado es válido. Instálelo o renuévelo desde el panel de su alojamiento.",
 "Das Zertifikat wird abgelehnt: %reason%. Assistenten verbinden sich nur mit einem Shop, dessen Zertifikat gültig ist. Installieren oder erneuern Sie es in der Verwaltung Ihres Hosters."),
"Nothing answers over HTTPS on this domain. Assistants only connect over HTTPS: enable a certificate for it from your hosting panel.": (
 "Rien ne répond en HTTPS sur ce domaine. Les assistants ne se connectent qu'en HTTPS : activez un certificat pour ce domaine depuis le panneau de votre hébergeur.",
 "Nada responde por HTTPS en este dominio. Los asistentes solo se conectan por HTTPS: active un certificado para él desde el panel de su alojamiento.",
 "Unter dieser Domain antwortet nichts über HTTPS. Assistenten verbinden sich nur über HTTPS: Aktivieren Sie in der Verwaltung Ihres Hosters ein Zertifikat für diese Domain."),
"The shop could not be reached over HTTPS: %reason%.": (
 "La boutique n'a pas pu être jointe en HTTPS : %reason%.",
 "No se ha podido acceder a la tienda por HTTPS: %reason%.",
 "Der Shop war über HTTPS nicht erreichbar: %reason%."),
"SSL in PrestaShop": (
 "SSL dans PrestaShop",
 "SSL en PrestaShop",
 "SSL in PrestaShop"),
"SSL is enabled.": (
 "Le SSL est activé.",
 "El SSL está activado.",
 "SSL ist aktiviert."),
"SSL is disabled, which is fine on a local shop. Enable it before the shop goes online.": (
 "Le SSL est désactivé, ce qui convient pour une boutique locale. Activez-le avant la mise en ligne.",
 "El SSL está desactivado, lo que es aceptable en una tienda local. Actívelo antes de poner la tienda en línea.",
 "SSL ist deaktiviert, was für einen lokalen Shop in Ordnung ist. Aktivieren Sie es, bevor der Shop online geht."),
"SSL is disabled. The shop and its back office answer over plain HTTP, and employees sign in unencrypted. Enable it in Shop parameters, General.": (
 "Le SSL est désactivé. La boutique et son back-office répondent en HTTP simple, et les employés se connectent sans chiffrement. Activez-le dans Paramètres de la boutique, Général.",
 "El SSL está desactivado. La tienda y su back office responden por HTTP sin cifrar, y los empleados inician sesión sin cifrado. Actívelo en Parámetros de la tienda, General.",
 "SSL ist deaktiviert. Der Shop und sein Backoffice antworten über unverschlüsseltes HTTP, und Mitarbeiter melden sich unverschlüsselt an. Aktivieren Sie es unter Shop-Parameter, Allgemein."),
"This address answered %status% instead of 200. Assistants read it to find out where to sign in, so none of them can connect until it works.": (
 "Cette adresse a répondu %status% au lieu de 200. Les assistants la lisent pour savoir où se connecter : aucun ne peut se connecter tant qu'elle ne fonctionne pas.",
 "Esta dirección respondió %status% en lugar de 200. Los asistentes la leen para saber dónde iniciar sesión: ninguno puede conectarse hasta que funcione.",
 "Diese Adresse hat mit %status% statt 200 geantwortet. Assistenten lesen sie, um zu erfahren, wo sie sich anmelden: Keiner kann sich verbinden, solange sie nicht funktioniert."),
"This address could not be reached: %reason%.": (
 "Cette adresse n'a pas pu être jointe : %reason%.",
 "No se ha podido acceder a esta dirección: %reason%.",
 "Diese Adresse war nicht erreichbar: %reason%."),
"The maintenance page answered instead of the module: this address does not reach it.": (
 "La page de maintenance a répondu à la place du module : cette adresse ne l'atteint pas.",
 "La página de mantenimiento respondió en lugar del módulo: esta dirección no llega hasta él.",
 "Die Wartungsseite hat statt des Moduls geantwortet: Diese Adresse erreicht es nicht."),
"Not checked: fix %causes% above first.": (
 "Non vérifié : corrigez d'abord %causes% ci-dessus.",
 "No comprobado: corrija primero %causes% más arriba.",
 "Nicht geprüft: Beheben Sie zuerst %causes% oben."),
"Go to the setting": (
 "Aller au réglage",
 "Ir al ajuste",
 "Zur Einstellung"),
"The administration folder is not known yet. Save the settings once and this resolves itself.": (
 "Le dossier d'administration n'est pas encore connu. Enregistrez les réglages une fois et le problème disparaît.",
 "La carpeta de administración aún no se conoce. Guarde los ajustes una vez y esto se resuelve solo.",
 "Der Verwaltungsordner ist noch nicht bekannt. Speichern Sie die Einstellungen einmal, dann erledigt sich das von selbst."),
"Authorization server document": (
 "Document du serveur d'autorisation",
 "Documento del servidor de autorización",
 "Dokument des Autorisierungsservers"),
"This address answered %status% instead of 200. Assistants read it to find out where to sign in, so none of them can connect until it works. Some hosting setups answer paths starting with .well-known themselves, before PrestaShop ever sees them; a rewrite rule sending that path to index.php fixes it.": (
 "Cette adresse a répondu %status% au lieu de 200. Les assistants la lisent pour savoir où se connecter : aucun ne pourra se connecter tant qu'elle ne fonctionne pas. Certains hébergements répondent eux-mêmes aux chemins commençant par .well-known, avant que PrestaShop ne les voie ; une règle de réécriture envoyant ce chemin vers index.php règle le problème.",
 "Esta dirección respondió %status% en lugar de 200. Los asistentes la leen para saber dónde iniciar sesión, así que ninguno podrá conectarse mientras no funcione. Algunos alojamientos responden ellos mismos a las rutas que empiezan por .well-known, antes de que PrestaShop las vea; una regla de reescritura que envíe esa ruta a index.php lo soluciona.",
 "Diese Adresse hat %status% statt 200 geantwortet. Assistenten lesen sie, um zu erfahren, wo sie sich anmelden sollen, daher kann sich keiner verbinden, solange sie nicht funktioniert. Manche Hosting-Umgebungen beantworten Pfade, die mit .well-known beginnen, selbst, bevor PrestaShop sie überhaupt sieht; eine Rewrite-Regel, die diesen Pfad an index.php weiterleitet, behebt das."),
"This address answered, but not with the expected document. Something else on the hosting is serving that path.": (
 "Cette adresse a répondu, mais pas avec le document attendu. Autre chose sur l'hébergement sert ce chemin.",
 "Esta dirección respondió, pero no con el documento esperado. Otra cosa en el alojamiento está sirviendo esa ruta.",
 "Diese Adresse hat geantwortet, aber nicht mit dem erwarteten Dokument. Etwas anderes auf dem Hosting liefert diesen Pfad aus."),
"Served correctly.": (
 "Servi correctement.",
 "Servido correctamente.",
 "Wird korrekt ausgeliefert."),
"Protected resource document": (
 "Document de la ressource protégée",
 "Documento del recurso protegido",
 "Dokument der geschützten Ressource"),
"This address answered %status% instead of the expected document.": (
 "Cette adresse a répondu %status% au lieu du document attendu.",
 "Esta dirección respondió %status% en lugar del documento esperado.",
 "Diese Adresse hat %status% statt des erwarteten Dokuments geantwortet."),
"MCP endpoint": (
 "Point d'entrée MCP",
 "Punto de entrada MCP",
 "MCP-Endpunkt"),
"The endpoint answered %status% where an unauthenticated call must answer 401.": (
 "Le point d'entrée a répondu %status% là où un appel non authentifié doit répondre 401.",
 "El punto de entrada respondió %status% donde una llamada no autenticada debe responder 401.",
 "Der Endpunkt hat %status% geantwortet, wo ein nicht authentifizierter Aufruf 401 antworten muss."),
"The endpoint answered 401 but without the challenge that tells an assistant where to sign in.": (
 "Le point d'entrée a répondu 401 mais sans l'en-tête qui indique à un assistant où se connecter.",
 "El punto de entrada respondió 401 pero sin la cabecera que indica al asistente dónde iniciar sesión.",
 "Der Endpunkt hat 401 geantwortet, aber ohne den Header, der einem Assistenten sagt, wo er sich anmelden soll."),
"The endpoint answers correctly, but the Authorization header never reached PHP: this hosting drops it. Assistants will always be treated as signed out. Adding a rewrite rule that copies the header into the environment fixes it.": (
 "Le point d'entrée répond correctement, mais l'en-tête Authorization n'est jamais arrivé jusqu'à PHP : cet hébergement le supprime. Les assistants seront toujours considérés comme déconnectés. Ajouter une règle de réécriture qui recopie l'en-tête dans l'environnement règle le problème.",
 "El punto de entrada responde correctamente, pero la cabecera Authorization nunca llegó a PHP: este alojamiento la elimina. Los asistentes siempre se considerarán desconectados. Añadir una regla de reescritura que copie la cabecera al entorno lo soluciona.",
 "Der Endpunkt antwortet korrekt, aber der Authorization-Header hat PHP nie erreicht: Dieses Hosting entfernt ihn. Assistenten gelten dadurch immer als abgemeldet. Eine Rewrite-Regel, die den Header in die Umgebung kopiert, behebt das."),
"Answers with the expected challenge, and credentials reach the module.": (
 "Répond avec l'en-tête attendu, et les identifiants arrivent bien jusqu'au module.",
 "Responde con la cabecera esperada, y las credenciales llegan al módulo.",
 "Antwortet mit dem erwarteten Header, und die Anmeldedaten erreichen das Modul."),
"Sign-in page": (
 "Page de connexion",
 "Página de inicio de sesión",
 "Anmeldeseite"),
"This page sends visitors elsewhere (%location%) instead of showing the sign-in form. Another module or a rule of the hosting redirects it, so no employee can approve an assistant. Exclude this address from that redirection.": (
 "Cette page envoie les visiteurs ailleurs (%location%) au lieu d'afficher le formulaire de connexion. Un autre module ou une règle de l'hébergement la redirige : aucun employé ne peut donc autoriser un assistant. Excluez cette adresse de cette redirection.",
 "Esta página envía a los visitantes a otro sitio (%location%) en lugar de mostrar el formulario de inicio de sesión. Otro módulo o una regla del alojamiento la redirige, así que ningún empleado puede autorizar a un asistente. Excluya esta dirección de esa redirección.",
 "Diese Seite schickt Besucher woandershin (%location%), statt das Anmeldeformular anzuzeigen. Ein anderes Modul oder eine Regel des Hostings leitet sie um, sodass kein Mitarbeiter einen Assistenten freigeben kann. Nehmen Sie diese Adresse von dieser Umleitung aus."),
"This page answered %status%, but not with the module's sign-in form. Something else on the shop answers this address in its place, so no employee can approve an assistant.": (
 "Cette page a répondu %status%, mais pas avec le formulaire de connexion du module. Autre chose sur la boutique répond à sa place à cette adresse : aucun employé ne peut donc autoriser un assistant.",
 "Esta página respondió %status%, pero no con el formulario de inicio de sesión del módulo. Otra cosa en la tienda responde en su lugar a esta dirección, así que ningún empleado puede autorizar a un asistente.",
 "Diese Seite hat %status% geantwortet, aber nicht mit dem Anmeldeformular des Moduls. Etwas anderes im Shop beantwortet diese Adresse an seiner Stelle, sodass kein Mitarbeiter einen Assistenten freigeben kann."),
"Shows the module's sign-in form.": (
 "Affiche le formulaire de connexion du module.",
 "Muestra el formulario de inicio de sesión del módulo.",
 "Zeigt das Anmeldeformular des Moduls an."),
"An application is asking to connect to your shop on your behalf.": (
 "Une application demande à se connecter à votre boutique en votre nom.",
 "Una aplicación solicita conectarse a su tienda en su nombre.",
 "Eine Anwendung möchte sich in Ihrem Namen mit Ihrem Shop verbinden."),
"Application": (
 "Application",
 "Aplicación",
 "Anwendung"),
"Identifier": (
 "Identifiant",
 "Identificador",
 "Kennung"),
"Signed in as": (
 "Connecté en tant que",
 "Conectado como",
 "Angemeldet als"),
"Shop": (
 "Boutique",
 "Tienda",
 "Shop"),
"Will be sent back to": (
 "Sera renvoyé vers",
 "Será redirigido a",
 "Wird zurückgeleitet an"),
"What it will be able to do": (
 "Ce qu'elle pourra faire",
 "Lo que podrá hacer",
 "Was sie tun können wird"),
"The application never gets more rights than your own account. You can disconnect it at any time from the module settings.": (
 "L'application n'obtient jamais plus de droits que votre propre compte. Vous pouvez la déconnecter à tout moment depuis les réglages du module.",
 "La aplicación nunca obtiene más permisos que su propia cuenta. Puede desconectarla en cualquier momento desde los ajustes del módulo.",
 "Die Anwendung erhält nie mehr Rechte als Ihr eigenes Konto. Sie können sie jederzeit in den Moduleinstellungen trennen."),
"Refuse": (
 "Refuser",
 "Rechazar",
 "Ablehnen"),
"Allow the connection": (
 "Autoriser la connexion",
 "Permitir la conexión",
 "Verbindung erlauben"),
"Address to give to your assistant": (
 "Adresse à donner à votre assistant",
 "Dirección que debe dar a su asistente",
 "Adresse für Ihren Assistenten"),
"Paste this address into Claude, ChatGPT, Mistral or any other MCP-compatible assistant. It will ask you to sign in to this shop and to approve the connection.": (
 "Collez cette adresse dans Claude, ChatGPT, Mistral ou tout autre assistant compatible MCP. Il vous demandera de vous connecter à cette boutique et d'autoriser la connexion.",
 "Pegue esta dirección en Claude, ChatGPT, Mistral o cualquier otro asistente compatible con MCP. Le pedirá que inicie sesión en esta tienda y que autorice la conexión.",
 "Fügen Sie diese Adresse in Claude, ChatGPT, Mistral oder einen anderen MCP-kompatiblen Assistenten ein. Er wird Sie bitten, sich in diesem Shop anzumelden und die Verbindung freizugeben."),
"Authorization server:": (
 "Serveur d'autorisation :",
 "Servidor de autorización:",
 "Autorisierungsserver:"),
"current shop": (
 "boutique courante",
 "tienda actual",
 "aktueller Shop"),
"Each shop has its own address and its own connections. An assistant connected to one shop reaches that shop only.": (
 "Chaque boutique a sa propre adresse et ses propres connexions. Un assistant connecté à une boutique n'atteint que celle-là.",
 "Cada tienda tiene su propia dirección y sus propias conexiones. Un asistente conectado a una tienda solo alcanza esa.",
 "Jeder Shop hat seine eigene Adresse und seine eigenen Verbindungen. Ein mit einem Shop verbundener Assistent erreicht nur diesen."),
"Diagnostic": (
 "Diagnostic",
 "Diagnóstico",
 "Diagnose"),
"Shop enabled": (
 "Boutique activée",
 "Tienda activada",
 "Shop aktiviert"),
"This shop is enabled.": (
 "Cette boutique est activée.",
 "Esta tienda está activada.",
 "Dieser Shop ist aktiviert."),
"This shop is disabled in the multistore settings. It serves nothing at all, so no assistant can reach it. Enable it to use the MCP server on this shop.": (
 "Cette boutique est désactivée dans les réglages multiboutique. Elle ne sert rien du tout, donc aucun assistant ne peut l'atteindre. Activez-la pour utiliser le serveur MCP sur cette boutique.",
 "Esta tienda está desactivada en los ajustes multitienda. No sirve nada en absoluto, así que ningún asistente puede alcanzarla. Actívela para usar el servidor MCP en esta tienda.",
 "Dieser Shop ist in den Multishop-Einstellungen deaktiviert. Er liefert überhaupt nichts aus, daher kann ihn kein Assistent erreichen. Aktivieren Sie ihn, um den MCP-Server fuer diesen Shop zu nutzen."),
"Shop open": (
 "Boutique ouverte",
 "Tienda abierta",
 "Shop geöffnet"),
"This shop is open.": (
 "Cette boutique est ouverte.",
 "Esta tienda está abierta.",
 "Dieser Shop ist geöffnet."),
"This shop is in maintenance. Assistants still connect and work: the MCP address belongs to you, not to your visitors. Turn off the MCP server above if you want it closed too.": (
 "Cette boutique est en maintenance. Les assistants se connectent et fonctionnent quand même : l'adresse MCP est la vôtre, pas celle de vos visiteurs. Désactivez le serveur MCP ci-dessus si vous voulez le fermer aussi.",
 "Esta tienda está en mantenimiento. Los asistentes se conectan y funcionan igualmente: la dirección MCP es suya, no de sus visitantes. Desactive el servidor MCP arriba si quiere cerrarlo también.",
 "Dieser Shop ist im Wartungsmodus. Assistenten verbinden sich und arbeiten weiterhin: Die MCP-Adresse gehört Ihnen, nicht Ihren Besuchern. Schalten Sie den MCP-Server oben ab, wenn Sie ihn ebenfalls schließen möchten."),
"Checks one shop the way an assistant would: it calls that shop's own addresses from the outside and reports what comes back.": (
 "Contrôle une boutique comme le ferait un assistant : les adresses propres à cette boutique sont appelées depuis l'extérieur et le résultat est affiché.",
 "Comprueba una tienda como lo haría un asistente: llama a las direcciones propias de esa tienda desde fuera y muestra lo que responden.",
 "Prüft einen Shop so, wie es ein Assistent tun würde: Die eigenen Adressen dieses Shops werden von außen aufgerufen und das Ergebnis wird angezeigt."),
"Run the diagnostic": (
 "Lancer le diagnostic",
 "Ejecutar el diagnóstico",
 "Diagnose starten"),
"Settings reserved for the shop administrator": (
 "Réglages réservés à l'administrateur de la boutique",
 "Ajustes reservados al administrador de la tienda",
 "Einstellungen dem Shop-Administrator vorbehalten"),
"Only an administrator of this shop can change the O'So MCP Server settings.": (
 "Les réglages d'O'So MCP Server sont modifiables uniquement par un administrateur de la boutique.",
 "Los ajustes de O'So MCP Server solo puede modificarlos un administrador de la tienda.",
 "Die Einstellungen von O'So MCP Server kann nur ein Administrator des Shops ändern."),
"Only an administrator of this shop can change the O'So MCP Server settings, and your account is not allowed to connect an assistant. Ask an administrator if you need one.": (
 "Les réglages d'O'So MCP Server sont modifiables uniquement par un administrateur de la boutique, et votre compte n'est pas autorisé à connecter un assistant. Demandez à un administrateur si vous en avez besoin.",
 "Los ajustes de O'So MCP Server solo puede modificarlos un administrador de la tienda, y su cuenta no está autorizada a conectar un asistente. Pídaselo a un administrador si lo necesita.",
 "Die Einstellungen von O'So MCP Server kann nur ein Administrator des Shops ändern, und Ihr Konto darf keinen Assistenten verbinden. Wenden Sie sich an einen Administrator, wenn Sie einen benötigen."),
"Copy": (
 "Copier",
 "Copiar",
 "Kopieren"),
"Copied": (
 "Copié",
 "Copiado",
 "Kopiert"),
"Your account may connect an assistant. Paste this address into it, then approve the connection when the shop asks you to sign in.": (
 "Votre compte peut connecter un assistant. Collez cette adresse dedans, puis autorisez la connexion quand la boutique vous demandera de vous identifier.",
 "Su cuenta puede conectar un asistente. Pegue esta dirección en él y autorice la conexión cuando la tienda le pida identificarse.",
 "Ihr Konto darf einen Assistenten verbinden. Fügen Sie diese Adresse dort ein und geben Sie die Verbindung frei, wenn der Shop Sie zur Anmeldung auffordert."),
"Settings": (
 "Réglages",
 "Ajustes",
 "Einstellungen"),
"MCP server": (
 "Serveur MCP",
 "Servidor MCP",
 "MCP-Server"),
"Enable the MCP server": (
 "Activer le serveur MCP",
 "Activar el servidor MCP",
 "MCP-Server aktivieren"),
"Yes": (
 "Oui",
 "Sí",
 "Ja"),
"No": (
 "Non",
 "No",
 "Nein"),
"Turning this off closes the endpoint immediately. Tokens already issued stop working.": (
 "Désactiver ferme le point d'entrée immédiatement. Les jetons déjà émis cessent de fonctionner.",
 "Desactivarlo cierra el punto de entrada de inmediato. Los tokens ya emitidos dejan de funcionar.",
 "Das Deaktivieren schließt den Endpunkt sofort. Bereits ausgegebene Token funktionieren nicht mehr."),
"Employees allowed to connect an assistant": (
 "Employés autorisés à connecter un assistant",
 "Empleados autorizados a conectar un asistente",
 "Mitarbeiter, die einen Assistenten verbinden dürfen"),
"Any employee": (
 "Tous les employés",
 "Cualquier empleado",
 "Alle Mitarbeiter"),
"An assistant never gets more rights than the employee who connected it. Leaving a profile out ends the connections its employees made.": (
 "Un assistant n'obtient jamais plus de droits que l'employé qui l'a connecté. Exclure un profil met fin aux connexions faites par ses employés.",
 "Un asistente nunca obtiene más permisos que el empleado que lo conectó. Excluir un perfil pone fin a las conexiones que hicieron sus empleados.",
 "Ein Assistent erhält nie mehr Rechte als der Mitarbeiter, der ihn verbunden hat. Wird ein Profil ausgeschlossen, enden die Verbindungen seiner Mitarbeiter."),
"OAuth 2.1": (
 "OAuth 2.1",
 "OAuth 2.1",
 "OAuth 2.1"),
"Access token lifetime (seconds)": (
 "Durée de vie du jeton d'accès (secondes)",
 "Duración del token de acceso (segundos)",
 "Gültigkeitsdauer des Zugriffstokens (Sekunden)"),
"Refresh token lifetime (seconds)": (
 "Durée de vie du jeton de renouvellement (secondes)",
 "Duración del token de renovación (segundos)",
 "Gültigkeitsdauer des Erneuerungstokens (Sekunden)"),
"How long an assistant can keep reconnecting on its own before the merchant has to approve it again.": (
 "Durée pendant laquelle un assistant peut se reconnecter tout seul avant que le marchand doive l'autoriser à nouveau.",
 "Tiempo durante el cual un asistente puede reconectarse solo antes de que el comerciante deba autorizarlo de nuevo.",
 "Zeitraum, in dem sich ein Assistent selbstständig wieder verbinden kann, bevor der Händler ihn erneut freigeben muss."),
"Replace the refresh token on every use": (
 "Remplacer le jeton de renouvellement à chaque utilisation",
 "Sustituir el token de renovación en cada uso",
 "Erneuerungstoken bei jeder Nutzung ersetzen"),
"Recommended. A token that is used twice then reveals a theft, and the shop cuts the whole connection.": (
 "Recommandé. Un jeton utilisé deux fois révèle alors un vol, et la boutique coupe toute la connexion.",
 "Recomendado. Un token usado dos veces revela entonces un robo, y la tienda corta toda la conexión.",
 "Empfohlen. Ein zweimal verwendetes Token verrät dann einen Diebstahl, und der Shop trennt die gesamte Verbindung."),
"Value of its own here": (
 "Valeur propre à ce niveau",
 "Valor propio en este nivel",
 "Eigener Wert auf dieser Ebene"),
"This box covers the look, the icon, the welcome and the questions of the chat. The name has its own.": (
 "Cette case vaut pour l'apparence, l'icône, l'accueil et les questions du chat. Le nom a la sienne.",
 "Esta casilla vale para la apariencia, el icono, la bienvenida y las preguntas del chat. El nombre tiene la suya.",
 "Dieses Kästchen gilt für das Aussehen, das Symbol, die Begrüßung und die Fragen des Chats. Der Name hat sein eigenes."),
"To write texts of its own here, tick the box of Appearance.": (
 "Pour écrire ici des textes propres à ce niveau, cochez la case d'Apparence.",
 "Para escribir aquí textos propios de este nivel, marque la casilla de Apariencia.",
 "Um hier eigene Texte zu schreiben, setzen Sie das Häkchen bei Aussehen."),
"inherited from the group": (
 "héritée du groupe",
 "heredado del grupo",
 "von der Gruppe geerbt"),
"inherited from all shops": (
 "héritée de toutes les boutiques",
 "heredado de todas las tiendas",
 "von allen Shops geerbt"),
"module default": (
 "valeur par défaut du module",
 "valor por defecto del módulo",
 "Standardwert des Moduls"),
"Security": (
 "Sécurité",
 "Seguridad",
 "Sicherheit"),
"Let applications identify themselves by address": (
 "Laisser les applications s'identifier par leur adresse",
 "Permitir que las aplicaciones se identifiquen por su dirección",
 "Anwendungen erlauben, sich über ihre Adresse auszuweisen"),
"This is how the Claude assistants connect. Turning it off will stop them from working.": (
 "C'est ainsi que les assistants Claude se connectent. Désactiver les empêchera de fonctionner.",
 "Así es como se conectan los asistentes Claude. Desactivarlo impedirá que funcionen.",
 "So verbinden sich die Claude-Assistenten. Ein Deaktivieren verhindert, dass sie funktionieren."),
"Let applications register themselves": (
 "Laisser les applications s'enregistrer elles-mêmes",
 "Permitir que las aplicaciones se registren por sí mismas",
 "Anwendungen erlauben, sich selbst zu registrieren"),
"Older way of connecting, kept for assistants that know nothing else. Registering costs nothing on its own: an application still has to be approved by an employee before it can do anything.": (
 "Ancienne manière de se connecter, conservée pour les assistants qui ne connaissent que celle-là. S'enregistrer ne donne rien en soi : une application doit toujours être autorisée par un employé avant de pouvoir agir.",
 "Forma antigua de conectarse, mantenida para los asistentes que solo conocen esa. Registrarse no da nada por sí mismo: una aplicación todavía debe ser autorizada por un empleado antes de poder actuar.",
 "Ältere Art der Verbindung, beibehalten für Assistenten, die nichts anderes kennen. Die Registrierung allein bewirkt nichts: Eine Anwendung muss weiterhin von einem Mitarbeiter freigegeben werden, bevor sie etwas tun kann."),
"Only allow these return addresses": (
 "N'autoriser que ces adresses de retour",
 "Permitir solo estas direcciones de retorno",
 "Nur diese Rückleitungsadressen zulassen"),
"Type a host name, for example claude.ai, and press Enter. Only these hosts can receive a connection, and an empty list refuses them all. Taking a host off ends the connections of the applications that use it. Desktop assistants and coding agents use your own computer and are always allowed; a self-hosted n8n needs its own host name added.": (
 "Saisissez un nom de domaine, par exemple claude.ai, puis appuyez sur Entrée. Seuls ces domaines peuvent recevoir une connexion, et une liste vide les refuse tous. Retirer un domaine met fin aux connexions des applications qui l'utilisent. Les assistants de bureau et les agents de code passent par votre propre ordinateur et sont toujours autorisés ; un n8n auto-hébergé demande d'ajouter son propre nom de domaine.",
 "Escriba un nombre de dominio, por ejemplo claude.ai, y pulse Intro. Solo estos dominios pueden recibir una conexión, y una lista vacía los rechaza todos. Quitar un dominio pone fin a las conexiones de las aplicaciones que lo usan. Los asistentes de escritorio y los agentes de código usan su propio ordenador y siempre están permitidos; un n8n autoalojado necesita que se añada su propio nombre de dominio.",
 "Geben Sie einen Hostnamen ein, zum Beispiel claude.ai, und drücken Sie Enter. Nur diese Hosts können eine Verbindung erhalten, und eine leere Liste lehnt alle ab. Wird ein Host entfernt, enden die Verbindungen der Anwendungen, die ihn nutzen. Desktop-Assistenten und Coding-Agenten laufen über Ihren eigenen Rechner und sind immer erlaubt; für ein selbst gehostetes n8n muss sein eigener Hostname hinzugefügt werden."),
"After the update, reconnect your assistants so that their access includes the new permissions.": (
 "Après la mise à jour, reconnectez vos assistants pour que leur accès inclue les nouvelles permissions.",
 "Después de la actualización, vuelva a conectar sus asistentes para que su acceso incluya los nuevos permisos.",
 "Verbinden Sie Ihre Assistenten nach dem Update erneut, damit ihr Zugriff die neuen Berechtigungen umfasst."),
"Support us": ("Nous soutenir", "Apóyenos", "Unterstützen Sie uns"),
"Thank you for using O'So MCP Server": (
 "Merci d'utiliser O'So MCP Server",
 "Gracias por usar O'So MCP Server",
 "Danke, dass Sie O'So MCP Server verwenden"),
"The module is free and open source. Your support funds new tools, tests on every PrestaShop version and updates.": (
 "Le module est gratuit et open source. Votre soutien finance les nouveaux outils, les tests sur chaque version de PrestaShop et les mises à jour.",
 "El módulo es gratuito y de código abierto. Su apoyo financia las nuevas herramientas, las pruebas en cada versión de PrestaShop y las actualizaciones.",
 "Das Modul ist kostenlos und Open Source. Ihre Unterstützung finanziert neue Werkzeuge, Tests auf jeder PrestaShop-Version und Updates."),
"A monthly or one-time donation, of the amount you choose, on GitHub Sponsors.": (
 "Un don mensuel ou ponctuel, du montant de votre choix, sur GitHub Sponsors.",
 "Una donación mensual o puntual, del importe que usted elija, en GitHub Sponsors.",
 "Eine monatliche oder einmalige Spende in der Höhe Ihrer Wahl, über GitHub Sponsors."),
"Later": ("Plus tard", "Más tarde", "Später"),
"Become a sponsor on GitHub": ("Devenir sponsor sur GitHub", "Hacerse patrocinador en GitHub", "Sponsor auf GitHub werden"),
"Add a host name": ("Ajouter un nom de domaine", "Añadir un nombre de dominio", "Hostnamen hinzufügen"),
"Clients the module works with:": ("Clients compatibles avec le module :", "Clientes compatibles con el módulo:", "Mit dem Modul kompatible Clients:"),
"Keep a security log": (
 "Tenir un journal de sécurité",
 "Mantener un registro de seguridad",
 "Ein Sicherheitsprotokoll führen"),
"Connections, approvals and refusals, kept for thirty days. Never contains a token.": (
 "Connexions, autorisations et refus, conservés trente jours. Ne contient jamais de jeton.",
 "Conexiones, autorizaciones y rechazos, conservados durante treinta días. Nunca contiene un token.",
 "Verbindungen, Freigaben und Ablehnungen, dreißig Tage lang aufbewahrt. Enthält nie ein Token."),
"Save": (
 "Enregistrer",
 "Guardar",
 "Speichern"),
"Connected assistants": (
 "Assistants connectés",
 "Asistentes conectados",
 "Verbundene Assistenten"),
"Approved by": (
 "Autorisé par",
 "Autorizado por",
 "Freigegeben von"),
"Profile": (
 "Profil",
 "Perfil",
 "Profil"),
"account disabled": (
 "compte désactivé",
 "cuenta desactivada",
 "Konto deaktiviert"),
"unknown": (
 "inconnu",
 "desconocido",
 "unbekannt"),
"Permissions": (
 "Permissions",
 "Permisos",
 "Berechtigungen"),
"Since": (
 "Depuis",
 "Desde",
 "Seit"),
"Disconnect": (
 "Déconnecter",
 "Desconectar",
 "Trennen"),
"No assistant is connected to this shop yet.": (
 "Aucun assistant n'est encore connecté à cette boutique.",
 "Todavía no hay ningún asistente conectado a esta tienda.",
 "Es ist noch kein Assistent mit diesem Shop verbunden."),
"Security log": (
 "Journal de sécurité",
 "Registro de seguridad",
 "Sicherheitsprotokoll"),
"Date": (
 "Date",
 "Fecha",
 "Datum"),
"Event": (
 "Événement",
 "Evento",
 "Ereignis"),
"Detail": (
 "Détail",
 "Detalle",
 "Detail"),
"1 change, undone": (
 "1 modification, annulée",
 "1 cambio, deshecho",
 "1 Änderung, rückgängig gemacht"),
"%count% changes, undone": (
 "%count% modifications, annulées",
 "%count% cambios, deshechos",
 "%count% Änderungen, rückgängig gemacht"),
"This call is no longer in the history.": (
 "Cet appel n'est plus dans l'historique.",
 "Esta llamada ya no está en el historial.",
 "Dieser Aufruf ist nicht mehr im Verlauf."),
"The change is in place again.": (
 "La modification est de nouveau en place.",
 "El cambio vuelve a estar aplicado.",
 "Die Änderung ist wieder in Kraft."),
"The call has been undone.": (
 "L'appel a été annulé.",
 "La llamada se ha deshecho.",
 "Der Aufruf wurde rückgängig gemacht."),
"This call could not be undone. The preview says why.": (
 "Cet appel n'a pas pu être annulé. L'aperçu dit pourquoi.",
 "No se ha podido deshacer esta llamada. La vista previa indica por qué.",
 "Dieser Aufruf konnte nicht rückgängig gemacht werden. Die Vorschau nennt den Grund."),
"Preview": (
 "Aperçu",
 "Vista previa",
 "Vorschau"),
"Field": (
 "Champ",
 "Campo",
 "Feld"),
"Before": (
 "Avant",
 "Antes",
 "Vorher"),
"After": (
 "Après",
 "Después",
 "Nachher"),
"Undone": (
 "Annulé",
 "Deshecho",
 "Rückgängig gemacht"),
"Repeat": (
 "Refaire",
 "Repetir",
 "Wiederholen"),
"Keep the history of changes": (
 "Tenir l'historique des modifications",
 "Mantener el historial de cambios",
 "Den Änderungsverlauf führen"),
"What each tool changes is kept for thirty days with the values it replaced, so a call can be previewed and undone from this page. Passwords and keys are never kept. Off, nothing is kept and nothing can be undone.": (
 "Ce que chaque outil modifie est gardé trente jours avec les valeurs remplacées : un appel peut ainsi être consulté et annulé depuis cette page. Les mots de passe et les clés ne sont jamais gardés. Désactivé, rien n'est gardé et rien ne peut être annulé.",
 "Lo que cambia cada herramienta se conserva treinta días con los valores sustituidos, para poder consultar y deshacer una llamada desde esta página. Las contraseñas y las claves nunca se conservan. Desactivado, no se conserva nada y nada se puede deshacer.",
 "Was jedes Tool ändert, wird dreißig Tage mit den ersetzten Werten aufbewahrt, damit ein Aufruf auf dieser Seite angesehen und rückgängig gemacht werden kann. Passwörter und Schlüssel werden nie aufbewahrt. Ausgeschaltet wird nichts aufbewahrt und nichts kann rückgängig gemacht werden."),
"Call": (
 "Appel",
 "Llamada",
 "Aufruf"),
"Employee": (
 "Employé",
 "Empleado",
 "Mitarbeiter"),
"Back office": (
 "Back-office",
 "Back office",
 "Back Office"),
"Result": (
 "Résultat",
 "Resultado",
 "Ergebnis"),
"The tool answered an error": (
 "L'outil a répondu par une erreur",
 "La herramienta respondió con un error",
 "Das Tool hat mit einem Fehler geantwortet"),
"Done": (
 "Fait",
 "Hecho",
 "Erledigt"),
"Duration": (
 "Durée",
 "Duración",
 "Dauer"),
"%count% kept, %undone% undone": (
 "%count% gardées, %undone% annulées",
 "%count% conservados, %undone% deshechos",
 "%count% aufbewahrt, %undone% rückgängig gemacht"),
"Undoes": (
 "Annule l'appel",
 "Deshace la llamada",
 "Macht rückgängig"),
"already undone": (
 "déjà annulée",
 "ya deshecha",
 "bereits rückgängig gemacht"),
"this kind of object is no longer known to the shop": (
 "ce type d'objet n'est plus connu de la boutique",
 "la tienda ya no conoce este tipo de objeto",
 "diese Art von Objekt kennt der Shop nicht mehr"),
"an object with this identifier exists again": (
 "un objet avec cet identifiant existe de nouveau",
 "vuelve a existir un objeto con este identificador",
 "ein Objekt mit dieser Kennung existiert wieder"),
"its values were not kept": (
 "ses valeurs n'ont pas été gardées",
 "sus valores no se guardaron",
 "seine Werte wurden nicht aufbewahrt"),
"the rows it was made of were not kept": (
 "les lignes dont il était fait n'ont pas été gardées",
 "las filas que lo componían no se guardaron",
 "die Zeilen, aus denen es bestand, wurden nicht aufbewahrt"),
"it no longer exists": (
 "n'existe plus",
 "ya no existe",
 "existiert nicht mehr"),
"changed since": (
 "modifié depuis",
 "modificado desde entonces",
 "seitdem geändert"),
"its table has no key to find it again by": (
 "sa table n'a pas de clé pour la retrouver",
 "su tabla no tiene clave para volver a encontrarla",
 "ihre Tabelle hat keinen Schlüssel, um sie wiederzufinden"),
"a row with this key exists again": (
 "une ligne avec cette clé existe de nouveau",
 "vuelve a existir una fila con esta clave",
 "eine Zeile mit diesem Schlüssel existiert wieder"),
"it held a value the history never keeps": (
 "elle contenait une valeur que l'historique ne garde jamais",
 "contenía un valor que el historial nunca guarda",
 "sie enthielt einen Wert, den der Verlauf nie aufbewahrt"),
"its copy is no longer kept": (
 "sa copie n'est plus gardée",
 "su copia ya no se guarda",
 "seine Kopie wird nicht mehr aufbewahrt"),
"no copy of it": (
 "aucune copie",
 "ninguna copia",
 "keine Kopie"),
"its copy could not be stored": (
 "sa copie n'a pas pu être enregistrée",
 "su copia no se pudo guardar",
 "seine Kopie konnte nicht gespeichert werden"),
"it holds the keys of the shop": (
 "il contient les clés de la boutique",
 "contiene las claves de la tienda",
 "sie enthält die Schlüssel des Shops"),
"it could not be read": (
 "il n'a pas pu être lu",
 "no se pudo leer",
 "sie konnte nicht gelesen werden"),
"it could not be copied": (
 "il n'a pas pu être copié",
 "no se pudo copiar",
 "sie konnte nicht kopiert werden"),
"a statement the history saw without its rows, and cannot put back": (
 "une requête que l'historique a vue sans ses lignes, et qu'il ne peut pas remettre",
 "una consulta que el historial vio sin sus filas y que no puede restablecer",
 "eine Anweisung, die der Verlauf ohne ihre Zeilen gesehen hat und nicht zurücksetzen kann"),
"not kept": (
 "non gardé",
 "no guardado",
 "nicht aufbewahrt"),
"the call changed more than the history keeps for one call: what it wrote past that was not kept, and an undo does not put it back. Put it back by hand or from a backup": (
 "l'appel a modifié plus que ce que l'historique garde pour un appel : ce qu'il a écrit au-delà n'a pas été gardé, et une annulation ne le remet pas. Remettez-le à la main ou depuis une sauvegarde",
 "la llamada modificó más de lo que el historial guarda para una llamada: lo que escribió más allá no se guardó, y deshacer no lo restablece. Restablézcalo a mano o desde una copia de seguridad",
 "der Aufruf hat mehr geändert, als der Verlauf für einen Aufruf aufbewahrt: Was er darüber hinaus geschrieben hat, wurde nicht aufbewahrt, und ein Rückgängigmachen stellt es nicht wieder her. Stellen Sie es von Hand oder aus einer Sicherung wieder her"),
"larger than %size% MB": (
 "plus de %size% Mo",
 "más de %size% MB",
 "größer als %size% MB"),
"the call touched more than %count% files": (
 "l'appel a touché plus de %count% fichiers",
 "la llamada tocó más de %count% archivos",
 "der Aufruf hat mehr als %count% Dateien berührt"),
"the call touched more than %size% MB of files": (
 "l'appel a touché plus de %size% Mo de fichiers",
 "la llamada tocó más de %size% MB de archivos",
 "der Aufruf hat mehr als %size% MB an Dateien berührt"),
"row of": (
 "ligne de",
 "fila de",
 "Zeile von"),
"file": (
 "fichier",
 "archivo",
 "Datei"),
"Cannot be undone:": (
 "Ne peut pas être annulée :",
 "No se puede deshacer:",
 "Kann nicht rückgängig gemacht werden:"),
"Stays: it records something that happened": (
 "Reste : c'est la trace de quelque chose qui a eu lieu",
 "Se queda: es el registro de algo que ocurrió",
 "Bleibt: Es hält fest, was geschehen ist"),
"Changed": (
 "Modifié",
 "Modificado",
 "Geändert"),
"Action": (
 "Action",
 "Acción",
 "Aktion"),
"Status": (
 "État",
 "Estado",
 "Status"),
"In place": (
 "En place",
 "Aplicado",
 "In Kraft"),
"Undo": (
 "Annuler",
 "Deshacer",
 "Rückgängig"),
"Object": (
 "Objet",
 "Objeto",
 "Objekt"),
"Added": (
 "Ajouté",
 "Añadido",
 "Hinzugefügt"),
"Deleted": (
 "Supprimé",
 "Eliminado",
 "Gelöscht"),
"Empty the log": (
 "Vider le journal",
 "Vaciar el registro",
 "Protokoll leeren"),
"Nothing logged yet.": (
 "Rien n'a encore été journalisé.",
 "Todavía no se ha registrado nada.",
 "Es wurde noch nichts protokolliert."),
"Available tools": (
 "Outils disponibles",
 "Herramientas disponibles",
 "Verfügbare Werkzeuge"),
"What an assistant may ask this shop to do, grouped by the permission an assistant is given for it. Choose, for a whole group or for each tool, whether it is offered to the assistants connected over MCP, to the built-in assistant, or to both. A group switched off holds back every tool in it, including those an update adds later, and switching it back on gives each tool its own switch again. A tool switched off in a column is offered to nobody there, whatever permissions their account holds. Tools published by another module carry that module name in front of theirs. Each module that publishes tools has a card: the switch of another module holds back all its tools at once, in both columns, and Manage tools shows its rows only.": (
 "Ce qu'un assistant peut demander à cette boutique, regroupé selon l'autorisation qu'un assistant reçoit pour cela. Choisissez, pour un groupe entier ou pour chaque outil, s'il est proposé aux assistants connectés en MCP, à l'assistant intégré, ou aux deux. Un groupe désactivé retient tous ses outils, y compris ceux qu'une mise à jour ajoutera, et le réactiver rend à chaque outil son propre interrupteur. Un outil désactivé dans une colonne n'y est proposé à personne, quels que soient les droits de son compte. Les outils publiés par un autre module portent le nom de ce module devant le leur. Chaque module qui publie des outils a sa carte : l'interrupteur d'un autre module retient tous ses outils d'un coup, dans les deux colonnes, et Gérer les outils n'affiche que ses lignes.",
 "Lo que un asistente puede pedir a esta tienda, agrupado según el permiso que recibe un asistente para ello. Elija, para un grupo entero o para cada herramienta, si se ofrece a los asistentes conectados por MCP, al asistente integrado o a ambos. Un grupo desactivado retiene todas sus herramientas, incluidas las que añada una actualización, y volver a activarlo devuelve a cada herramienta su propio interruptor. Una herramienta desactivada en una columna no se ofrece allí a nadie, sean cuales sean los permisos de su cuenta. Las herramientas publicadas por otro módulo llevan delante el nombre de ese módulo. Cada módulo que publica herramientas tiene su tarjeta: el interruptor de otro módulo retiene todas sus herramientas a la vez, en las dos columnas, y Gestionar las herramientas solo muestra sus filas.",
 "Was ein Assistent von diesem Shop verlangen darf, gruppiert nach der Berechtigung, die ein Assistent dafür erhält. Wählen Sie für eine ganze Gruppe oder für jedes Werkzeug, ob es den über MCP verbundenen Assistenten, dem integrierten Assistenten oder beiden angeboten wird. Eine ausgeschaltete Gruppe hält alle ihre Werkzeuge zurück, auch die, die ein Update später hinzufügt, und das erneute Einschalten gibt jedem Werkzeug seinen eigenen Schalter zurück. Ein in einer Spalte ausgeschaltetes Werkzeug wird dort niemandem angeboten, unabhängig von den Rechten seines Kontos. Werkzeuge anderer Module tragen deren Modulnamen vor dem eigenen. Jedes Modul, das Werkzeuge veröffentlicht, hat eine Karte: Der Schalter eines anderen Moduls hält alle seine Werkzeuge auf einmal zurück, in beiden Spalten, und Werkzeuge verwalten zeigt nur seine Zeilen."),
"Search a tool": (
 "Rechercher un outil",
 "Buscar una herramienta",
 "Ein Werkzeug suchen"),
"Connection": (
 "Connexion",
 "Conexión",
 "Verbindung"),
"Orders - read": (
 "Commandes - lecture",
 "Pedidos - lectura",
 "Bestellungen - lesen"),
"Orders - changes": (
 "Commandes - modifications",
 "Pedidos - cambios",
 "Bestellungen - Änderungen"),
"Catalog - read": (
 "Catalogue - lecture",
 "Catálogo - lectura",
 "Katalog - lesen"),
"Catalog - changes": (
 "Catalogue - modifications",
 "Catálogo - cambios",
 "Katalog - Änderungen"),
"Stock - read": (
 "Stock - lecture",
 "Stock - lectura",
 "Lagerbestand - lesen"),
"Stock - changes": (
 "Stock - modifications",
 "Stock - cambios",
 "Lagerbestand - Änderungen"),
"Customers - read": (
 "Clients - lecture",
 "Clientes - lectura",
 "Kunden - lesen"),
"Customers - changes": (
 "Clients - modifications",
 "Clientes - cambios",
 "Kunden - Änderungen"),
"SEO - read": (
 "SEO - lecture",
 "SEO - lectura",
 "SEO - lesen"),
"SEO - changes": (
 "SEO - modifications",
 "SEO - cambios",
 "SEO - Änderungen"),
"Statistics - read": (
 "Statistiques - lecture",
 "Estadísticas - lectura",
 "Statistiken - lesen"),
"Pages - changes": (
 "Pages - modifications",
 "Páginas - cambios",
 "Seiten - Änderungen"),
"Pages - read": (
 "Pages - lecture",
 "Páginas - lectura",
 "Seiten - lesen"),
"Modules - read": (
 "Modules - lecture",
 "Módulos - lectura",
 "Module - lesen"),
"Modules - changes": (
 "Modules - modifications",
 "Módulos - cambios",
 "Module - Änderungen"),
"Modules - upload": (
 "Modules - envoi",
 "Módulos - subida",
 "Module - Hochladen"),
"Design - read": (
 "Apparence - lecture",
 "Diseño - lectura",
 "Design - lesen"),
"Design - changes": (
 "Apparence - modifications",
 "Diseño - cambios",
 "Design - Änderungen"),
"Performance - read": (
 "Performances - lecture",
 "Rendimiento - lectura",
 "Leistung - lesen"),
"Performance - changes": (
 "Performances - modifications",
 "Rendimiento - cambios",
 "Leistung - Änderungen"),
"Show or hide the tools of this group": (
 "Afficher ou masquer les outils de ce groupe",
 "Mostrar u ocultar las herramientas de este grupo",
 "Die Werkzeuge dieser Gruppe ein- oder ausblenden"),
"Show or hide the prompts of this group": (
 "Afficher ou masquer les prompts de ce groupe",
 "Mostrar u ocultar los prompts de este grupo",
 "Die Prompts dieser Gruppe ein- oder ausblenden"),
"Always on": (
 "Toujours actif",
 "Siempre activo",
 "Immer an"),
"group switched off": (
 "groupe désactivé",
 "grupo desactivado",
 "Gruppe ausgeschaltet"),
"Search a prompt": (
 "Rechercher un prompt",
 "Buscar un prompt",
 "Einen Prompt suchen"),
"No tool matches this search.": (
 "Aucun outil ne correspond à cette recherche.",
 "Ninguna herramienta coincide con esta búsqueda.",
 "Kein Werkzeug entspricht dieser Suche."),
"No prompt matches this search.": (
 "Aucun prompt ne correspond à cette recherche.",
 "Ningún prompt coincide con esta búsqueda.",
 "Kein Prompt entspricht dieser Suche."),
"(filtered from %all%)": (
 "(filtré sur %all%)",
 "(filtrado de %all%)",
 "(gefiltert aus %all%)"),
"On": (
 "Actif",
 "Activo",
 "Aktiv"),
"Tool": (
 "Outil",
 "Herramienta",
 "Werkzeug"),
"Changes": (
 "Modifie",
 "Modifica",
 "Ändert"),
"Also write in PrestaShop's logs": (
 "Écrire aussi dans les journaux de PrestaShop",
 "Escribir también en los registros de PrestaShop",
 "Auch in die Protokolle von PrestaShop schreiben"),
"Each event also goes to Advanced Parameters > Logs, with its result and the employee: never the detail of the line nor an IP address. PrestaShop never empties those logs.": (
 "Chaque événement va aussi dans Paramètres avancés > Logs, avec son résultat et l'employé : jamais le détail de la ligne ni une adresse IP. PrestaShop ne vide jamais ces journaux.",
 "Cada evento va también a Parámetros avanzados > Registros, con su resultado y el empleado: nunca el detalle de la línea ni una dirección IP. PrestaShop nunca vacía esos registros.",
 "Jedes Ereignis geht auch nach Erweiterte Einstellungen > Log-Dateien, mit seinem Ergebnis und dem Mitarbeiter: nie das Detail der Zeile oder eine IP-Adresse. PrestaShop leert diese Protokolle nie."),
"This module": (
 "Ce module",
 "Este módulo",
 "Dieses Modul"),
"No tool is available on this shop.": (
 "Aucun outil n'est disponible sur cette boutique.",
 "No hay ninguna herramienta disponible en esta tienda.",
 "Auf diesem Shop ist kein Werkzeug verfügbar."),
"Get an order": (
 "Lire une commande",
 "Leer un pedido",
 "Eine Bestellung abrufen"),
"List order statuses": (
 "Lister les statuts de commande",
 "Listar los estados de pedido",
 "Bestellstatus auflisten"),
"Create an order status": (
 "Créer un statut de commande",
 "Crear un estado de pedido",
 "Einen Bestellstatus anlegen"),
"Edit an order status": (
 "Modifier un statut de commande",
 "Editar un estado de pedido",
 "Einen Bestellstatus bearbeiten"),
"Delete an order status": (
 "Supprimer un statut de commande",
 "Eliminar un estado de pedido",
 "Einen Bestellstatus löschen"),
"List customer groups": (
 "Lister les groupes de clients",
 "Listar los grupos de clientes",
 "Kundengruppen auflisten"),
"Get a customer group": (
 "Afficher un groupe de clients",
 "Ver un grupo de clientes",
 "Eine Kundengruppe anzeigen"),
"Change a customer group": (
 "Modifier un groupe de clients",
 "Modificar un grupo de clientes",
 "Eine Kundengruppe ändern"),
"Change the default customer groups": (
 "Modifier les groupes de clients par défaut",
 "Modificar los grupos de clientes por defecto",
 "Die Standard-Kundengruppen ändern"),
"Create a customer group": (
 "Créer un groupe de clients",
 "Crear un grupo de clientes",
 "Eine Kundengruppe erstellen"),
"Delete a customer group": (
 "Supprimer un groupe de clients",
 "Eliminar un grupo de clientes",
 "Eine Kundengruppe löschen"),
"List return statuses": (
 "Lister les statuts de retour",
 "Listar los estados de devolución",
 "Rückgabestatus auflisten"),
"List carriers": (
 "Lister les transporteurs",
 "Listar los transportistas",
 "Versanddienste auflisten"),
"Read a carrier": (
 "Lire un transporteur",
 "Leer un transportista",
 "Einen Versanddienst lesen"),
"Create a carrier": (
 "Créer un transporteur",
 "Crear un transportista",
 "Einen Versanddienst anlegen"),
"Change a carrier": (
 "Modifier un transporteur",
 "Modificar un transportista",
 "Einen Versanddienst ändern"),
"Delete a carrier": (
 "Supprimer un transporteur",
 "Eliminar un transportista",
 "Einen Versanddienst löschen"),
"List zones": (
 "Lister les zones",
 "Listar las zonas",
 "Zonen auflisten"),
"Create a zone": (
 "Créer une zone",
 "Crear una zona",
 "Eine Zone anlegen"),
"Change a zone": (
 "Modifier une zone",
 "Modificar una zona",
 "Eine Zone ändern"),
"Delete a zone": (
 "Supprimer une zone",
 "Eliminar una zona",
 "Eine Zone löschen"),
"List countries": (
 "Lister les pays",
 "Listar los países",
 "Länder auflisten"),
"Create a return status": (
 "Créer un statut de retour",
 "Crear un estado de devolución",
 "Einen Rückgabestatus anlegen"),
"Change a return status": (
 "Modifier un statut de retour",
 "Modificar un estado de devolución",
 "Einen Rückgabestatus ändern"),
"Delete a return status": (
 "Supprimer un statut de retour",
 "Eliminar un estado de devolución",
 "Einen Rückgabestatus löschen"),
"List the history of changes": (
 "Lister l'historique des modifications",
 "Listar el historial de cambios",
 "Den Änderungsverlauf auflisten"),
"Undo a call": (
 "Annuler un appel",
 "Deshacer una llamada",
 "Einen Aufruf rückgängig machen"),
"Undo a change": (
 "Annuler une modification",
 "Deshacer un cambio",
 "Eine Änderung rückgängig machen"),
"Find what an assistant changed in the shop and put it back - the history of calls, what each one changed, and the undo of one call.": (
 "Retrouver ce qu'un assistant a modifié dans la boutique et le remettre - l'historique des appels, ce que chacun a modifié, et l'annulation d'un appel.",
 "Encontrar lo que un asistente cambió en la tienda y restaurarlo - el historial de llamadas, lo que cambió cada una y la anulación de una llamada.",
 "Finden, was ein Assistent im Shop geändert hat, und es zurücksetzen - der Verlauf der Aufrufe, was jeder geändert hat, und das Rückgängigmachen eines Aufrufs."),
"Test the connection": (
 "Tester la connexion",
 "Probar la conexión",
 "Die Verbindung testen"),
"Put a file on the shop": (
 "Déposer un fichier sur la boutique",
 "Dejar un archivo en la tienda",
 "Eine Datei im Shop ablegen"),
"Get a file from the shop": (
 "Récupérer un fichier de la boutique",
 "Obtener un archivo de la tienda",
 "Eine Datei aus dem Shop abrufen"),
"Search orders": (
 "Rechercher des commandes",
 "Buscar pedidos",
 "Bestellungen suchen"),
"List categories": (
 "Lister les catégories",
 "Listar las categorías",
 "Kategorien auflisten"),
"List brands": (
 "Lister les marques",
 "Listar las marcas",
 "Marken auflisten"),
"List brand addresses": (
 "Lister les adresses des marques",
 "Listar las direcciones de las marcas",
 "Markenadressen auflisten"),
"Get a brand address": (
 "Lire une adresse de marque",
 "Leer una dirección de marca",
 "Markenadresse lesen"),
"Add a brand address": (
 "Ajouter une adresse de marque",
 "Añadir una dirección de marca",
 "Markenadresse hinzufügen"),
"Change a brand address": (
 "Modifier une adresse de marque",
 "Modificar una dirección de marca",
 "Markenadresse ändern"),
"Delete a brand address": (
 "Supprimer une adresse de marque",
 "Eliminar una dirección de marca",
 "Markenadresse löschen"),
"Delete a brand": (
 "Supprimer une marque",
 "Eliminar una marca",
 "Marke löschen"),
"Get a brand": (
 "Lire une marque",
 "Leer una marca",
 "Eine Marke abrufen"),
"Create a brand": (
 "Créer une marque",
 "Crear una marca",
 "Eine Marke anlegen"),
"Change a brand": (
 "Modifier une marque",
 "Modificar una marca",
 "Eine Marke ändern"),
"Enable or disable a brand": (
 "Activer ou désactiver une marque",
 "Activar o desactivar una marca",
 "Eine Marke aktivieren oder deaktivieren"),
"List suppliers": (
 "Lister les fournisseurs",
 "Listar los proveedores",
 "Lieferanten auflisten"),
"Delete a supplier": (
 "Supprimer un fournisseur",
 "Eliminar un proveedor",
 "Lieferanten löschen"),
"Delete a customer": (
 "Supprimer un client",
 "Eliminar un cliente",
 "Kunden löschen"),
"Transform a guest into a customer account": (
 "Transformer un invité en compte client",
 "Convertir un invitado en cuenta de cliente",
 "Gast in ein Kundenkonto umwandeln"),
"Get a supplier": (
 "Lire un fournisseur",
 "Leer un proveedor",
 "Einen Lieferanten abrufen"),
"Create a customer": (
 "Créer un client",
 "Crear un cliente",
 "Einen Kunden anlegen"),
"Change a customer": (
 "Modifier un client",
 "Modificar un cliente",
 "Einen Kunden ändern"),
"Change the customers of this shop: create and edit customer accounts": (
 "Modifier les clients de cette boutique : créer et modifier des comptes clients",
 "Modificar los clientes de esta tienda: crear y modificar cuentas de cliente",
 "Die Kunden dieses Shops ändern: Kundenkonten anlegen und bearbeiten"),
"Create a supplier": (
 "Créer un fournisseur",
 "Crear un proveedor",
 "Einen Lieferanten anlegen"),
"Change a supplier": (
 "Modifier un fournisseur",
 "Modificar un proveedor",
 "Einen Lieferanten ändern"),
"Enable or disable a supplier": (
 "Activer ou désactiver un fournisseur",
 "Activar o desactivar un proveedor",
 "Einen Lieferanten aktivieren oder deaktivieren"),
"List attributes": (
 "Lister les attributs",
 "Listar los atributos",
 "Attribute auflisten"),
"Get an attribute group": (
 "Lire un groupe d'attributs",
 "Leer un grupo de atributos",
 "Eine Attributgruppe abrufen"),
"Get an attribute value": (
 "Lire une valeur d'attribut",
 "Leer un valor de atributo",
 "Einen Attributwert abrufen"),
"Create an attribute group": (
 "Créer un groupe d'attributs",
 "Crear un grupo de atributos",
 "Eine Attributgruppe anlegen"),
"Change an attribute group": (
 "Modifier un groupe d'attributs",
 "Modificar un grupo de atributos",
 "Eine Attributgruppe ändern"),
"Create an attribute value": (
 "Créer une valeur d'attribut",
 "Crear un valor de atributo",
 "Einen Attributwert anlegen"),
"Change an attribute value": (
 "Modifier une valeur d'attribut",
 "Modificar un valor de atributo",
 "Einen Attributwert ändern"),
"List features": (
 "Lister les caractéristiques",
 "Listar las características",
 "Merkmale auflisten"),
"Get a feature": (
 "Lire une caractéristique",
 "Leer una característica",
 "Ein Merkmal abrufen"),
"Create a feature": (
 "Créer une caractéristique",
 "Crear una característica",
 "Ein Merkmal anlegen"),
"Change a feature": (
 "Modifier une caractéristique",
 "Modificar una característica",
 "Ein Merkmal ändern"),
"Get a feature value": (
 "Lire une valeur de caractéristique",
 "Leer un valor de característica",
 "Einen Merkmalswert abrufen"),
"Create a feature value": (
 "Créer une valeur de caractéristique",
 "Crear un valor de característica",
 "Einen Merkmalswert anlegen"),
"Change a feature value": (
 "Modifier une valeur de caractéristique",
 "Modificar un valor de característica",
 "Einen Merkmalswert ändern"),
"List tax rules": (
    "Lister les règles de taxes",
    "Listar las reglas de impuestos",
    "Steuerregeln auflisten"),
"Get a tax rule": (
 "Lire une règle de taxes",
 "Leer una regla de impuestos",
 "Eine Steuerregel abrufen"),
"Create a tax rule": (
 "Créer une règle de taxes",
 "Crear una regla de impuestos",
 "Eine Steuerregel anlegen"),
"Update a tax rule": (
 "Modifier une règle de taxes",
 "Modificar una regla de impuestos",
 "Eine Steuerregel ändern"),
"Delete a tax rule": (
 "Supprimer une règle de taxes",
 "Eliminar una regla de impuestos",
 "Eine Steuerregel löschen"),
"Add a country to a tax rule": (
 "Ajouter un pays à une règle de taxes",
 "Añadir un país a una regla de impuestos",
 "Einer Steuerregel ein Land hinzufügen"),
"Change a country of a tax rule": (
 "Modifier un pays d'une règle de taxes",
 "Modificar un país de una regla de impuestos",
 "Ein Land einer Steuerregel ändern"),
"Delete a country from a tax rule": (
 "Supprimer un pays d'une règle de taxes",
 "Eliminar un país de una regla de impuestos",
 "Ein Land aus einer Steuerregel löschen"),
"List taxes": (
 "Lister les taxes",
 "Listar los impuestos",
 "Steuern auflisten"),
"List module positions": (
 "Lister les positions des modules",
 "Listar las posiciones de los módulos",
 "Modulpositionen auflisten"),
"List shops": (
 "Lister les boutiques",
 "Listar las tiendas",
 "Shops auflisten"),
"List languages": (
 "Lister les langues",
 "Listar los idiomas",
 "Sprachen auflisten"),
"List states": (
 "Lister les états",
 "Listar los estados",
 "Staaten auflisten"),
"Create a state": (
 "Créer un état",
 "Crear un estado",
 "Einen Staat anlegen"),
"Change a state": (
 "Modifier un état",
 "Modificar un estado",
 "Einen Staat ändern"),
"Delete a state": (
 "Supprimer un état",
 "Eliminar un estado",
 "Einen Staat löschen"),
"Read a country": (
 "Lire un pays",
 "Leer un país",
 "Ein Land lesen"),
"Read the localization settings": (
 "Lire les paramètres de localisation",
 "Leer los parámetros de localización",
 "Die Lokalisierungseinstellungen lesen"),
"Change the localization settings": (
 "Modifier les paramètres de localisation",
 "Modificar los parámetros de localización",
 "Die Lokalisierungseinstellungen ändern"),
"Read the general settings": (
 "Lire les paramètres généraux",
 "Leer los parámetros generales",
 "Die allgemeinen Einstellungen lesen"),
"Change the general settings": (
 "Modifier les paramètres généraux",
 "Modificar los parámetros generales",
 "Die allgemeinen Einstellungen ändern"),
"Change the credit slip options": (
 "Modifier les options des avoirs",
 "Modificar las opciones de las facturas por abono",
 "Die Optionen der Gutschriften ändern"),
"Change the delivery slip options": (
 "Modifier les options des bons de livraison",
 "Modificar las opciones de los albaranes de entrega",
 "Die Optionen der Lieferscheine ändern"),
"Change the invoice options": (
 "Modifier les options de facturation",
 "Modificar las opciones de facturación",
 "Die Rechnungsoptionen ändern"),
"Change the merchandise return options": (
 "Modifier les options de retour produits",
 "Modificar las opciones de devolución de mercancía",
 "Die Optionen für Warenrücksendungen ändern"),
"List the newsletter registrations": (
 "Lister les inscriptions à la newsletter",
 "Listar las suscripciones al boletín",
 "Die Newsletter-Anmeldungen auflisten"),
"Unsubscribe a newsletter visitor": (
 "Désinscrire un visiteur de la newsletter",
 "Dar de baja a un visitante del boletín",
 "Einen Besucher vom Newsletter abmelden"),
"Export newsletter addresses": (
 "Exporter les adresses de la newsletter",
 "Exportar las direcciones del boletín",
 "Newsletter-Adressen exportieren"),
"Remove a product from a merchandise return": (
 "Retirer un produit d'un retour produit",
 "Quitar un producto de una devolución de mercancía",
 "Ein Produkt aus einer Warenrücksendung entfernen"),
"Change the status of a merchandise return": (
 "Modifier le statut d'un retour produit",
 "Cambiar el estado de una devolución de mercancía",
 "Den Status einer Warenrücksendung ändern"),
"Read a merchandise return": (
 "Lire un retour produit",
 "Leer una devolución de mercancía",
 "Eine Warenrücksendung lesen"),
"Change an order message": (
 "Modifier un message de commande",
 "Modificar un mensaje de pedido",
 "Eine Bestellnachricht ändern"),
"Delete an order message": (
 "Supprimer un message de commande",
 "Eliminar un mensaje de pedido",
 "Eine Bestellnachricht löschen"),
"Create an order message": (
 "Créer un message de commande",
 "Crear un mensaje de pedido",
 "Eine Bestellnachricht erstellen"),
"List the order messages": (
 "Lister les messages de commande",
 "Listar los mensajes de pedido",
 "Die Bestellnachrichten auflisten"),
"List the merchandise returns": (
 "Lister les retours produits",
 "Listar las devoluciones de mercancía",
 "Die Warenrücksendungen auflisten"),
"Read the credit slip options": (
 "Lire les options des avoirs",
 "Leer las opciones de las facturas por abono",
 "Die Optionen der Gutschriften lesen"),
"Read the delivery slip options": (
 "Lire les options des bons de livraison",
 "Leer las opciones de los albaranes de entrega",
 "Die Optionen der Lieferscheine lesen"),
"Read the invoice options": (
 "Lire les options de facturation",
 "Leer las opciones de facturación",
 "Die Rechnungsoptionen lesen"),
"Read the merchandise return options": (
 "Lire les options de retour produits",
 "Leer las opciones de devolución de mercancía",
 "Die Optionen für Warenrücksendungen lesen"),
"Read the maintenance settings": (
 "Lire les paramètres de maintenance",
 "Leer los parámetros de mantenimiento",
 "Die Wartungseinstellungen lesen"),
"Read the shipping preferences": (
 "Lire les préférences de livraison",
 "Leer las preferencias de envío",
 "Die Versandeinstellungen lesen"),
"Change the shipping preferences": (
 "Modifier les préférences de livraison",
 "Cambiar las preferencias de envío",
 "Die Versandeinstellungen ändern"),
"Read the payment preferences": (
 "Lire les préférences de paiement",
 "Leer las preferencias de pago",
 "Die Zahlungseinstellungen lesen"),
"Change the payment restrictions": (
 "Modifier les restrictions de paiement",
 "Cambiar las restricciones de pago",
 "Die Zahlungsbeschränkungen ändern"),
"Read the e-mail settings": (
 "Lire les paramètres des e-mails",
 "Leer los parámetros de correo electrónico",
 "Die E-Mail-Einstellungen lesen"),
"Change the e-mail settings": (
 "Modifier les paramètres des e-mails",
 "Cambiar los parámetros de correo electrónico",
 "Die E-Mail-Einstellungen ändern"),
"List the sent e-mails": (
 "Lister les e-mails envoyés",
 "Listar los correos electrónicos enviados",
 "Die gesendeten E-Mails auflisten"),
"List the social titles": (
 "Lister les titres de civilité",
 "Listar los tratamientos",
 "Die Anreden auflisten"),
"Create a social title": (
 "Créer un titre de civilité",
 "Crear un tratamiento",
 "Eine Anrede anlegen"),
"Change a social title": (
 "Modifier un titre de civilité",
 "Modificar un tratamiento",
 "Eine Anrede ändern"),
"Delete a social title": (
 "Supprimer un titre de civilité",
 "Eliminar un tratamiento",
 "Eine Anrede löschen"),
"Delete a sent e-mail from the list": (
 "Supprimer un e-mail envoyé de la liste",
 "Eliminar un correo electrónico enviado de la lista",
 "Eine gesendete E-Mail aus der Liste löschen"),
"Erase the list of sent e-mails": (
 "Effacer la liste des e-mails envoyés",
 "Borrar la lista de correos electrónicos enviados",
 "Die Liste der gesendeten E-Mails leeren"),
"Send a test e-mail": (
 "Envoyer un e-mail de test",
 "Enviar un correo electrónico de prueba",
 "Eine Test-E-Mail senden"),
"Read the order settings": (
 "Lire les paramètres des commandes",
 "Leer los parámetros de pedidos",
 "Die Bestellungseinstellungen lesen"),
"Read the product settings": (
 "Lire les paramètres des produits",
 "Leer los parámetros de productos",
 "Die Produkteinstellungen lesen"),
"Read the search settings": (
 "Lire les paramètres de la recherche",
 "Leer los parámetros de búsqueda",
 "Die Sucheinstellungen lesen"),
"Rebuild the search index": (
 "Reconstruire l'index de recherche",
 "Reconstruir el índice de búsqueda",
 "Den Suchindex neu aufbauen"),
"Change the search settings": (
 "Modifier les paramètres de la recherche",
 "Cambiar los parámetros de búsqueda",
 "Die Sucheinstellungen ändern"),
"Change the product settings": (
 "Modifier les paramètres des produits",
 "Cambiar los parámetros de productos",
 "Die Produkteinstellungen ändern"),
"Change the required customer fields": (
 "Modifier les champs clients obligatoires",
 "Modificar los campos de cliente obligatorios",
 "Die Pflichtfelder der Kunden ändern"),
"Read the required customer fields": (
 "Lire les champs clients obligatoires",
 "Leer los campos de cliente obligatorios",
 "Die Pflichtfelder der Kunden lesen"),
"Change the required address fields": (
 "Modifier les champs d'adresse obligatoires",
 "Modificar los campos de dirección obligatorios",
 "Die Pflichtfelder der Adressen ändern"),
"Create a customer address": (
 "Créer une adresse client",
 "Crear una dirección de cliente",
 "Kundenadresse anlegen"),
"Change a customer address": (
 "Modifier une adresse client",
 "Modificar una dirección de cliente",
 "Kundenadresse ändern"),
"Delete a customer address": (
 "Supprimer une adresse client",
 "Eliminar una dirección de cliente",
 "Kundenadresse löschen"),
"Read the required address fields": (
 "Lire les champs d'adresse obligatoires",
 "Leer los campos de dirección obligatorios",
 "Die Pflichtfelder der Adressen lesen"),
"Read the customer settings": (
 "Lire les paramètres clients",
 "Leer los parámetros de clientes",
 "Die Kundeneinstellungen lesen"),
"Change the customer settings": (
 "Modifier les paramètres clients",
 "Cambiar los parámetros de clientes",
 "Die Kundeneinstellungen ändern"),
"List the contacts": (
 "Lister les contacts",
 "Listar los contactos",
 "Die Kontakte auflisten"),
"List the stores": (
 "Lister les magasins",
 "Listar las tiendas",
 "Die Geschäfte auflisten"),
"Create a store": (
 "Créer un magasin",
 "Crear una tienda",
 "Ein Geschäft anlegen"),
"Change a store": (
 "Modifier un magasin",
 "Modificar una tienda",
 "Ein Geschäft ändern"),
"Delete a store": (
 "Supprimer un magasin",
 "Eliminar una tienda",
 "Ein Geschäft löschen"),
"Add a shop page to SEO & URLs": (
 "Ajouter une page de la boutique dans SEO et URL",
 "Añadir una página de la tienda en SEO y URL",
 "Eine Shop-Seite in SEO und URL hinzufügen"),
"Delete a shop page from SEO & URLs": (
 "Supprimer une page de la boutique dans SEO et URL",
 "Eliminar una página de la tienda en SEO y URL",
 "Eine Shop-Seite aus SEO und URL löschen"),
"List the search engines": (
 "Lister les moteurs de recherche",
 "Listar los motores de búsqueda",
 "Die Suchmaschinen auflisten"),
"Create a search engine": (
 "Créer un moteur de recherche",
 "Crear un motor de búsqueda",
 "Eine Suchmaschine anlegen"),
"Change a search engine": (
 "Modifier un moteur de recherche",
 "Modificar un motor de búsqueda",
 "Eine Suchmaschine ändern"),
"Delete a search engine": (
 "Supprimer un moteur de recherche",
 "Eliminar un motor de búsqueda",
 "Eine Suchmaschine löschen"),
"Get the contact details of the shop": (
 "Lire les coordonnées de la boutique",
 "Leer los datos de contacto de la tienda",
 "Die Kontaktdaten des Shops lesen"),
"Change the contact details of the shop": (
 "Modifier les coordonnées de la boutique",
 "Modificar los datos de contacto de la tienda",
 "Die Kontaktdaten des Shops ändern"),
"Create a contact": (
 "Créer un contact",
 "Crear un contacto",
 "Einen Kontakt anlegen"),
"Change a contact": (
 "Modifier un contact",
 "Modificar un contacto",
 "Einen Kontakt ändern"),
"Delete a contact": (
 "Supprimer un contact",
 "Eliminar un contacto",
 "Einen Kontakt löschen"),
"Change the order settings": (
 "Modifier les paramètres des commandes",
 "Cambiar los parámetros de pedidos",
 "Die Bestellungseinstellungen ändern"),
"Import a localization pack": (
 "Importer un pack de localisation",
 "Importar un paquete de localización",
 "Ein Lokalisierungspaket importieren"),
"Change the maintenance settings": (
 "Modifier les paramètres de maintenance",
 "Modificar los parámetros de mantenimiento",
 "Die Wartungseinstellungen ändern"),
"Read the country options": (
 "Lire les options des pays",
 "Leer las opciones de los países",
 "Die Länderoptionen lesen"),
"Change the country options": (
 "Modifier les options des pays",
 "Modificar las opciones de los países",
 "Länderoptionen ändern"),
"Change a country": (
 "Modifier un pays",
 "Modificar un país",
 "Ein Land ändern"),
"Read a currency": (
 "Lire une devise",
 "Leer una moneda",
 "Eine Währung lesen"),
"Change a language": (
 "Modifier une langue",
 "Modificar un idioma",
 "Eine Sprache ändern"),
"Delete a language": (
 "Supprimer une langue",
 "Eliminar un idioma",
 "Eine Sprache löschen"),
"Add or update a language from PrestaShop": (
 "Ajouter ou mettre à jour une langue depuis PrestaShop",
 "Añadir o actualizar un idioma desde PrestaShop",
 "Eine Sprache von PrestaShop hinzufügen oder aktualisieren"),
"List the translations of a language": (
 "Lister les traductions d'une langue",
 "Listar las traducciones de un idioma",
 "Die Übersetzungen einer Sprache auflisten"),
"Change a translation of a language": (
 "Modifier une traduction d'une langue",
 "Cambiar una traducción de un idioma",
 "Eine Übersetzung einer Sprache ändern"),
"Export the translations of a language": (
 "Exporter les traductions d'une langue",
 "Exportar las traducciones de un idioma",
 "Die Übersetzungen einer Sprache exportieren"),
"Add a language": (
 "Ajouter une langue",
 "Añadir un idioma",
 "Eine Sprache hinzufügen"),
"Change a currency": (
 "Modifier une devise",
 "Modificar una moneda",
 "Eine Währung ändern"),
"Add a currency": (
 "Ajouter une devise",
 "Añadir una moneda",
 "Eine Währung hinzufügen"),
"Delete a currency": (
 "Supprimer une devise",
 "Eliminar una moneda",
 "Eine Währung löschen"),
"Update the exchange rates": (
 "Mettre à jour les taux de change",
 "Actualizar los tipos de cambio",
 "Die Wechselkurse aktualisieren"),
"List currencies": (
 "Lister les devises",
 "Listar las monedas",
 "Währungen auflisten"),
"Create a tax": (
 "Créer une taxe",
 "Crear un impuesto",
 "Eine Steuer anlegen"),
"Change a tax": (
 "Modifier une taxe",
 "Modificar un impuesto",
 "Eine Steuer ändern"),
"Delete a tax": (
 "Supprimer une taxe",
 "Eliminar un impuesto",
 "Eine Steuer löschen"),
"Read the tax options": (
 "Lire les options de taxe",
 "Leer las opciones de impuestos",
 "Steueroptionen lesen"),
"Change the tax options": (
 "Modifier les options de taxe",
 "Modificar las opciones de impuestos",
 "Steueroptionen ändern"),
"List files": (
 "Lister les fichiers",
 "Listar los archivos",
 "Dateien auflisten"),
"Search products": (
 "Rechercher des produits",
 "Buscar productos",
 "Produkte suchen"),
"Get a product": (
 "Lire un produit",
 "Leer un producto",
 "Ein Produkt abrufen"),
"Create a product": (
 "Créer un produit",
 "Crear un producto",
 "Ein Produkt anlegen"),
"Change a product": (
 "Modifier un produit",
 "Modificar un producto",
 "Ein Produkt ändern"),
"Switch a product on or off": (
 "Activer ou désactiver un produit",
 "Activar o desactivar un producto",
 "Ein Produkt aktivieren oder deaktivieren"),
"Delete a product": (
 "Supprimer un produit",
 "Eliminar un producto",
 "Ein Produkt löschen"),
"Get a category": (
 "Lire une catégorie",
 "Leer una categoría",
 "Eine Kategorie abrufen"),
"Category KPIs": (
 "Indicateurs des catégories",
 "Indicadores de categorías",
 "Kategorie-Kennzahlen"),
"Create a category": (
 "Créer une catégorie",
 "Crear una categoría",
 "Eine Kategorie anlegen"),
"Change a category": (
 "Modifier une catégorie",
 "Modificar una categoría",
 "Eine Kategorie ändern"),
"Show or hide a category": (
 "Afficher ou masquer une catégorie",
 "Mostrar u ocultar una categoría",
 "Eine Kategorie ein- oder ausblenden"),
"Delete a category": (
 "Supprimer une catégorie",
 "Eliminar una categoría",
 "Eine Kategorie löschen"),
"Delete a feature": (
 "Supprimer une caractéristique",
 "Eliminar una característica",
 "Ein Merkmal löschen"),
"Delete a feature value": (
 "Supprimer une valeur de caractéristique",
 "Eliminar un valor de característica",
 "Einen Merkmalswert löschen"),
"Delete an attribute group": (
 "Supprimer un groupe d'attributs",
 "Eliminar un grupo de atributos",
 "Eine Attributgruppe löschen"),
"Delete an attribute value": (
 "Supprimer une valeur d'attribut",
 "Eliminar un valor de atributo",
 "Einen Attributwert löschen"),
"Get the stock of a product": (
 "Lire le stock d'un produit",
 "Leer el stock de un producto",
 "Den Bestand eines Produkts abrufen"),
"Set the stock of a product": (
 "Régler le stock d'un produit",
 "Ajustar el stock de un producto",
 "Den Bestand eines Produkts festlegen"),
"List low stock": (
 "Lister les stocks bas",
 "Listar el stock bajo",
 "Niedrigen Bestand auflisten"),
"List stock movements": (
 "Lister les mouvements de stock",
 "Listar los movimientos de stock",
 "Lagerbewegungen auflisten"),
"Search customers": (
 "Rechercher des clients",
 "Buscar clientes",
 "Kunden suchen"),
"Get a customer": (
 "Lire un client",
 "Leer un cliente",
 "Einen Kunden abrufen"),
"Change the status of an order": (
 "Changer le statut d'une commande",
 "Cambiar el estado de un pedido",
 "Den Status einer Bestellung ändern"),
"Set the tracking number of an order": (
 "Renseigner le numéro de suivi d'une commande",
 "Indicar el número de seguimiento de un pedido",
 "Die Sendungsnummer einer Bestellung eintragen"),
"Add a discount to an order": (
 "Ajouter une remise à une commande",
 "Añadir un descuento a un pedido",
 "Einer Bestellung einen Rabatt hinzufügen"),
"Remove a discount from an order": (
 "Supprimer une remise d'une commande",
 "Eliminar un descuento de un pedido",
 "Einen Rabatt aus einer Bestellung entfernen"),
"Change an address of an order": (
 "Modifier une adresse d'une commande",
 "Cambiar una dirección de un pedido",
 "Eine Adresse einer Bestellung ändern"),
"Change the carrier of an order": (
 "Modifier le transporteur d'une commande",
 "Cambiar el transportista de un pedido",
 "Den Versanddienstleister einer Bestellung ändern"),
"Resend the email of an order status": (
 "Renvoyer l'e-mail d'un statut de commande",
 "Reenviar el correo de un estado de pedido",
 "Die E-Mail eines Bestellstatus erneut senden"),
"Add a message to an order": (
 "Ajouter un message à une commande",
 "Añadir un mensaje a un pedido",
 "Einer Bestellung eine Nachricht hinzufügen"),
"Set the private note of an order": (
 "Renseigner la note privée d'une commande",
 "Indicar la nota privada de un pedido",
 "Die private Notiz einer Bestellung eintragen"),
"Record a payment for an order": (
 "Enregistrer un paiement pour une commande",
 "Registrar un pago de un pedido",
 "Eine Zahlung für eine Bestellung erfassen"),
"Issue a partial refund on an order": (
 "Effectuer un remboursement partiel sur une commande",
 "Realizar un reembolso parcial de un pedido",
 "Eine Teilerstattung für eine Bestellung vornehmen"),
"Issue a standard refund on an order": (
 "Effectuer un remboursement standard sur une commande",
 "Realizar un reembolso estándar de un pedido",
 "Eine Standarderstattung für eine Bestellung vornehmen"),
"Return products of an order": (
 "Retourner des produits d'une commande",
 "Devolver productos de un pedido",
 "Produkte einer Bestellung zurücknehmen"),
"Cancel products of an order": (
 "Annuler des produits d'une commande",
 "Cancelar productos de un pedido",
 "Produkte einer Bestellung stornieren"),
"Add a product to an order": (
 "Ajouter un produit à une commande",
 "Añadir un producto a un pedido",
 "Ein Produkt zu einer Bestellung hinzufügen"),
"Edit a product line of an order": (
 "Modifier une ligne de produit d'une commande",
 "Editar una línea de producto de un pedido",
 "Eine Produktzeile einer Bestellung bearbeiten"),
"Remove a product line from an order": (
 "Supprimer une ligne de produit d'une commande",
 "Eliminar una línea de producto de un pedido",
 "Eine Produktzeile aus einer Bestellung entfernen"),
"Generate the invoice of an order": (
 "Générer la facture d'une commande",
 "Generar la factura de un pedido",
 "Die Rechnung einer Bestellung erstellen"),
"Set the note on an invoice": (
 "Définir la note d'une facture",
 "Establecer la nota de una factura",
 "Die Notiz einer Rechnung festlegen"),
"Create an order": (
 "Créer une commande",
 "Crear un pedido",
 "Eine Bestellung anlegen"),
"Get a document of an order": (
 "Obtenir un document d'une commande",
 "Obtener un documento de un pedido",
 "Ein Dokument einer Bestellung abrufen"),
"Change the currency of an order": (
 "Changer la devise d'une commande",
 "Cambiar la moneda de un pedido",
 "Die Währung einer Bestellung ändern"),
"Audit the SEO of products": (
 "Auditer le SEO des produits",
 "Auditar el SEO de los productos",
 "Das SEO der Produkte prüfen"),
"Audit the SEO of categories": (
 "Auditer le SEO des catégories",
 "Auditar el SEO de las categorías",
 "Das SEO der Kategorien prüfen"),
"Audit the SEO of CMS pages": (
 "Auditer le SEO des pages CMS",
 "Auditar el SEO de las páginas CMS",
 "Das SEO der CMS-Seiten prüfen"),
"Audit the SEO of brands": (
 "Auditer le SEO des marques",
 "Auditar el SEO de las marcas",
 "Das SEO der Marken prüfen"),
"List the shop pages and their SEO": (
 "Lister les pages de la boutique et leur SEO",
 "Listar las páginas de la tienda y su SEO",
 "Die Seiten des Shops und ihr SEO auflisten"),
"Read the SEO and URL settings": (
 "Lire les réglages SEO et URL",
 "Leer los ajustes de SEO y URL",
 "Die SEO- und URL-Einstellungen lesen"),
"Change the schema of URLs": (
 "Modifier le schéma des URL",
 "Modificar el esquema de las URL",
 "Das URL-Schema ändern"),
"Change the SEO and URL settings": (
 "Modifier les réglages SEO et URL",
 "Modificar los ajustes de SEO y URL",
 "Die SEO- und URL-Einstellungen ändern"),
"Read the robots.txt file": (
 "Lire le fichier robots.txt",
 "Leer el archivo robots.txt",
 "Die Datei robots.txt lesen"),
"Audit a public page of the shop": (
 "Auditer une page publique de la boutique",
 "Auditar una página pública de la tienda",
 "Eine öffentliche Seite des Shops prüfen"),
"Check the links of the shop's public pages": (
 "Vérifier les liens des pages publiques de la boutique",
 "Comprobar los enlaces de las páginas públicas de la tienda",
 "Die Links der öffentlichen Seiten des Shops prüfen"),
"Audit the shop's sitemaps": (
 "Auditer les sitemaps de la boutique",
 "Auditar los sitemaps de la tienda",
 "Die Sitemaps des Shops prüfen"),
"Compare a product page with its structured data": (
 "Comparer une page produit avec ses données structurées",
 "Comparar una página de producto con sus datos estructurados",
 "Eine Produktseite mit ihren strukturierten Daten vergleichen"),
"Audit how complete products are for answer engines": (
 "Auditer la complétude des produits pour les moteurs de réponse",
 "Auditar la completitud de los productos para los motores de respuesta",
 "Die Vollständigkeit der Produkte für Antwortmaschinen prüfen"),
"Check whether AI crawlers can read the shop": (
 "Vérifier si les robots d'IA peuvent lire la boutique",
 "Comprobar si los rastreadores de IA pueden leer la tienda",
 "Prüfen, ob KI-Crawler den Shop lesen können"),
"Check the structured data of the shop's pages": (
 "Vérifier les données structurées des pages de la boutique",
 "Comprobar los datos estructurados de las páginas de la tienda",
 "Strukturierte Daten der Shopseiten prüfen"),
"Count the visits sent by AI assistants": (
 "Compter les visites envoyées par les assistants IA",
 "Contar las visitas enviadas por los asistentes de IA",
 "Von KI-Assistenten gesendete Besuche zählen"),
"Audit the store policy pages": (
 "Auditer les pages de conditions de la boutique",
 "Auditar las páginas de políticas de la tienda",
 "Die Richtlinienseiten des Shops prüfen"),
"Read the llms.txt file": (
 "Lire le fichier llms.txt",
 "Leer el archivo llms.txt",
 "Die Datei llms.txt lesen"),
"Generate the robots.txt file": (
 "Générer le fichier robots.txt",
 "Generar el archivo robots.txt",
 "Die Datei robots.txt erzeugen"),
"Generate the llms.txt file": (
 "Générer le fichier llms.txt",
 "Generar el archivo llms.txt",
 "Die Datei llms.txt erzeugen"),
"Create a CMS page": (
 "Créer une page CMS",
 "Crear una página CMS",
 "Eine CMS-Seite erstellen"),
"Change a CMS page": (
 "Modifier une page CMS",
 "Modificar una página CMS",
 "Eine CMS-Seite ändern"),
"Delete a CMS page": (
 "Supprimer une page CMS",
 "Eliminar una página CMS",
 "Eine CMS-Seite löschen"),
"Change the SEO of a CMS page": (
 "Modifier le SEO d'une page CMS",
 "Cambiar el SEO de una página CMS",
 "Das SEO einer CMS-Seite ändern"),
"Change the SEO of a shop page": (
 "Modifier le SEO d'une page de la boutique",
 "Cambiar el SEO de una página de la tienda",
 "Das SEO einer Shop-Seite ändern"),
"Change the shop's SEO settings, page titles and descriptions, robots.txt and llms.txt": (
 "Modifier les réglages SEO de la boutique, les titres et descriptions des pages, le robots.txt et le llms.txt",
 "Cambiar los ajustes de SEO de la tienda, los títulos y descripciones de las páginas, el robots.txt y el llms.txt",
 "Die SEO-Einstellungen des Shops, die Titel und Beschreibungen der Seiten, die robots.txt und die llms.txt ändern"),
"Read the statistics of this shop: revenue, orders, products sold and new customers over a period": (
 "Lire les statistiques de cette boutique : chiffre d'affaires, commandes, produits vendus et nouveaux clients sur une période",
 "Leer las estadísticas de esta tienda: volumen de negocio, pedidos, productos vendidos y nuevos clientes en un periodo",
 "Die Statistiken dieses Shops lesen: Umsatz, Bestellungen, verkaufte Produkte und Neukunden über einen Zeitraum"),
"Get a sales summary": (
 "Obtenir un résumé des ventes",
 "Obtener un resumen de las ventas",
 "Eine Verkaufsübersicht abrufen"),
"List best-selling products": (
 "Lister les meilleures ventes",
 "Listar los productos más vendidos",
 "Meistverkaufte Produkte auflisten"),
"Change the content pages of this shop: their titles, texts, categories and whether they are displayed": (
 "Modifier les pages de contenu de cette boutique : leurs titres, textes, catégories et leur affichage",
 "Cambiar las páginas de contenido de esta tienda: sus títulos, textos, categorías y si se muestran",
 "Die Inhaltsseiten dieses Shops ändern: ihre Titel, Texte, Kategorien und ob sie angezeigt werden"),
"Read the content pages of this shop: their titles, addresses and categories, displayed or not": (
 "Lire les pages de contenu de cette boutique : leurs titres, adresses et catégories, affichées ou non",
 "Leer las páginas de contenido de esta tienda: sus títulos, direcciones y categorías, mostradas o no",
 "Die Inhaltsseiten dieses Shops lesen: ihre Titel, Adressen und Kategorien, angezeigt oder nicht"),
"List content pages": (
 "Lister les pages de contenu",
 "Listar las páginas de contenido",
 "Inhaltsseiten auflisten"),
"Get a content page": (
 "Lire une page de contenu",
 "Leer una página de contenido",
 "Eine Inhaltsseite abrufen"),
"Read a CMS page category": (
 "Lire une catégorie de pages CMS",
 "Leer una categoría de páginas CMS",
 "Eine CMS-Seitenkategorie lesen"),
"Update a CMS page category": (
 "Modifier une catégorie de pages CMS",
 "Modificar una categoría de páginas CMS",
 "Eine CMS-Seitenkategorie ändern"),
"Create a CMS page category": (
 "Créer une catégorie de pages CMS",
 "Crear una categoría de páginas CMS",
 "Eine CMS-Seitenkategorie erstellen"),
"Delete a CMS page category": (
 "Supprimer une catégorie de pages CMS",
 "Eliminar una categoría de páginas CMS",
 "Eine CMS-Seitenkategorie löschen"),
"Read how the shop appears to search engines: titles, descriptions, URLs, robots.txt, sitemap and public pages": (
 "Lire comment la boutique apparaît aux moteurs de recherche : titres, descriptions, URL, robots.txt, sitemap et pages publiques",
 "Leer cómo aparece la tienda en los buscadores: títulos, descripciones, URL, robots.txt, sitemap y páginas públicas",
 "Lesen, wie der Shop für Suchmaschinen erscheint: Titel, Beschreibungen, URLs, robots.txt, Sitemap und öffentliche Seiten"),
"Audit and improve SEO": (
 "Auditer et améliorer le SEO",
 "Auditar y mejorar el SEO",
 "SEO prüfen und verbessern"),
"Find what holds the shop back in search results, fix it with the merchant's approval, and check the public pages afterwards.": (
 "Trouver ce qui freine la boutique dans les résultats de recherche, le corriger avec l'accord du marchand, puis vérifier les pages publiques.",
 "Encontrar lo que frena a la tienda en los resultados de búsqueda, corregirlo con la aprobación del comerciante y comprobar después las páginas públicas.",
 "Finden, was den Shop in den Suchergebnissen bremst, es mit Zustimmung des Händlers beheben und danach die öffentlichen Seiten prüfen."),
"Products, categories, pages or the whole shop": (
 "Produits, catégories, pages ou toute la boutique",
 "Productos, categorías, páginas o toda la tienda",
 "Produkte, Kategorien, Seiten oder der ganze Shop"),
"Get recommended by AI assistants": (
 "Être recommandé par les assistants IA",
 "Ser recomendado por los asistentes de IA",
 "Von KI-Assistenten empfohlen werden"),
"Check that answer engines and AI assistants can read the shop and trust its product data, and fix what they would miss.": (
 "Vérifier que les moteurs de réponse et les assistants IA peuvent lire la boutique et se fier à ses données produits, et corriger ce qui leur échapperait.",
 "Comprobar que los motores de respuesta y los asistentes de IA pueden leer la tienda y confiar en sus datos de producto, y corregir lo que se les escaparía.",
 "Prüfen, dass Antwortmaschinen und KI-Assistenten den Shop lesen und seinen Produktdaten vertrauen können, und beheben, was ihnen entgehen würde."),
"Name, reference or ean13 of a product to start from": (
 "Nom, référence ou ean13 d'un produit par lequel commencer",
 "Nombre, referencia o ean13 de un producto por el que empezar",
 "Name, Referenz oder EAN13 eines Produkts, mit dem begonnen wird"),
"view": (
 "voir",
 "ver",
 "ansehen"),
"add": (
 "ajouter",
 "añadir",
 "hinzufügen"),
"edit": (
 "modifier",
 "modificar",
 "bearbeiten"),
"delete": (
 "supprimer",
 "eliminar",
 "löschen"),
"Previous": (
 "Précédent",
 "Anterior",
 "Zurück"),
"Next": (
 "Suivant",
 "Siguiente",
 "Weiter"),
"Tools %from% to %to% of %total%": (
 "Outils %from% à %to% sur %total%",
 "Herramientas %from% a %to% de %total%",
 "Werkzeuge %from% bis %to% von %total%"),
"Compact list of tools": (
 "Liste compacte des outils",
 "Lista compacta de herramientas",
 "Kompakte Werkzeugliste"),
"Connected assistants receive seven tools instead of the whole list: they search the tool they need, then run it. Lighter for assistants that struggle with many tools; they make one or two more calls before acting. The same permissions and switches apply. After a change, assistants on the latest version of the protocol follow it after the delay above; the others, ChatGPT among them today, once you refresh their tools in their settings. The built-in assistant is not affected.": (
 "Les assistants connectés reçoivent sept outils au lieu de la liste complète : ils cherchent l'outil dont ils ont besoin, puis le lancent. Plus léger pour les assistants que trop d'outils gênent ; ils font un ou deux appels de plus avant d'agir. Les mêmes droits et les mêmes interrupteurs s'appliquent. Après un changement, les assistants qui utilisent la dernière version du protocole le suivent après le délai ci-dessus ; les autres, dont ChatGPT aujourd'hui, une fois leurs outils rafraîchis dans leurs réglages. L'assistant intégré n'est pas concerné.",
 "Los asistentes conectados reciben siete herramientas en lugar de la lista completa: buscan la herramienta que necesitan y luego la ejecutan. Más ligero para los asistentes a los que molestan muchas herramientas; hacen una o dos llamadas más antes de actuar. Se aplican los mismos permisos e interruptores. Tras un cambio, los asistentes que usan la última versión del protocolo lo siguen tras el plazo indicado arriba; los demás, entre ellos ChatGPT hoy, cuando actualice sus herramientas en sus ajustes. El asistente integrado no se ve afectado.",
 "Verbundene Assistenten erhalten sieben Werkzeuge statt der ganzen Liste: Sie suchen das Werkzeug, das sie brauchen, und führen es dann aus. Leichter für Assistenten, die mit vielen Werkzeugen nicht zurechtkommen; sie brauchen vor dem Handeln ein oder zwei Aufrufe mehr. Es gelten dieselben Berechtigungen und Schalter. Nach einer Änderung übernehmen Assistenten mit der neuesten Version des Protokolls sie nach der oben eingestellten Frist; die anderen, derzeit auch ChatGPT, sobald Sie ihre Werkzeuge in ihren Einstellungen aktualisieren. Der integrierte Assistent ist nicht betroffen."),
"Compact mode on": (
 "Mode compact activé",
 "Modo compacto activado",
 "Kompaktmodus an"),
"Compact mode off": (
 "Mode compact désactivé",
 "Modo compacto desactivado",
 "Kompaktmodus aus"),
"Search the shop tools": (
 "Chercher les outils de la boutique",
 "Buscar las herramientas de la tienda",
 "Werkzeuge des Shops suchen"),
"Run a read tool": (
 "Lancer un outil de lecture",
 "Ejecutar una herramienta de lectura",
 "Ein Lesewerkzeug ausführen"),
"Run one change on several items": (
 "Lancer une même modification sur plusieurs éléments",
 "Ejecutar un mismo cambio en varios elementos",
 "Dieselbe Änderung für mehrere Elemente ausführen"),
"Run a tool that changes the shop": (
 "Lancer un outil qui modifie la boutique",
 "Ejecutar una herramienta que modifica la tienda",
 "Ein Werkzeug ausführen, das den Shop ändert"),
"How long an assistant keeps the list of tools": (
 "Durée pendant laquelle un assistant garde la liste des outils",
 "Tiempo durante el cual un asistente conserva la lista de herramientas",
 "Wie lange ein Assistent die Werkzeugliste behält"),
"In seconds, between 10 and 3600. This shop cannot tell an assistant that the list changed - there is no connection open to it. Assistants on the latest version of the protocol read the list again once this has run out; the others, ChatGPT among them today, keep it until you refresh their tools in their own settings. Lower it while you are adding tools, raise it back afterwards. 300 by default.": (
 "En secondes, entre 10 et 3600. Cette boutique ne peut pas prévenir un assistant que la liste a changé - aucune connexion ne reste ouverte vers lui. Les assistants qui utilisent la dernière version du protocole relisent la liste une fois ce délai écoulé ; les autres, dont ChatGPT aujourd'hui, la gardent jusqu'à ce que vous rafraîchissiez leurs outils dans leurs propres réglages. Abaissez-le pendant que vous ajoutez des outils, remontez-le ensuite. 300 par défaut.",
 "En segundos, entre 10 y 3600. Esta tienda no puede avisar a un asistente de que la lista ha cambiado - no hay ninguna conexión abierta hacia él. Los asistentes que usan la última versión del protocolo vuelven a leer la lista cuando termina este plazo; los demás, entre ellos ChatGPT hoy, la conservan hasta que actualice sus herramientas en sus propios ajustes. Redúzcalo mientras añade herramientas y vuelva a subirlo después. 300 por defecto.",
 "In Sekunden, zwischen 10 und 3600. Dieser Shop kann einem Assistenten nicht mitteilen, dass sich die Liste geändert hat - es bleibt keine Verbindung zu ihm offen. Assistenten mit der neuesten Version des Protokolls lesen die Liste nach Ablauf dieser Frist neu; die anderen, derzeit auch ChatGPT, behalten sie, bis Sie ihre Werkzeuge in ihren eigenen Einstellungen aktualisieren. Senken Sie den Wert, während Sie Werkzeuge hinzufügen, und erhöhen Sie ihn danach wieder. Standardmäßig 300."),
"Available prompts": (
 "Prompts disponibles",
 "Prompts disponibles",
 "Verfügbare Prompts"),
"Prompt": (
 "Prompt",
 "Prompt",
 "Prompt"),
"Prompts %from% to %to% of %total%": (
 "Prompts %from% à %to% sur %total%",
 "Prompts %from% a %to% de %total%",
 "Prompts %from% bis %to% von %total%"),
"No prompt is available on this shop.": (
 "Aucun prompt n'est disponible sur cette boutique.",
 "No hay ningún prompt disponible en esta tienda.",
 "Auf diesem Shop ist kein Prompt verfügbar."),
"A prompt is a guided task you start yourself from your assistant menu. It costs nothing until you pick it, then hands the assistant step-by-step instructions for using the tools. A prompt published by another module puts that module words into your assistant, which is why you can switch each one off here. A prompt is also held back where a group of the tools it guides is switched off. Each module that publishes prompts has a card: the switch of another module holds back all its prompts at once, in both columns, and Manage prompts shows its rows only.": (
 "Un prompt est une tâche guidée que vous lancez vous-même depuis le menu de votre assistant. Il ne coûte rien tant que vous ne le choisissez pas, puis il donne à l'assistant les instructions pas à pas pour utiliser les outils. Un prompt publié par un autre module place les mots de ce module dans votre assistant, et c'est pourquoi vous pouvez désactiver chacun ici. Un prompt est aussi retenu là où un groupe des outils qu'il guide est désactivé. Chaque module qui publie des prompts a sa carte : l'interrupteur d'un autre module retient tous ses prompts d'un coup, dans les deux colonnes, et Gérer les prompts n'affiche que ses lignes.",
 "Un prompt es una tarea guiada que usted mismo inicia desde el menú de su asistente. No cuesta nada mientras no lo elija; después da al asistente las instrucciones paso a paso para usar las herramientas. Un prompt publicado por otro módulo coloca las palabras de ese módulo en su asistente, y por eso puede desactivar cada uno aquí. Un prompt también queda retenido allí donde un grupo de las herramientas que guía está desactivado. Cada módulo que publica prompts tiene su tarjeta: el interruptor de otro módulo retiene todos sus prompts a la vez, en las dos columnas, y Gestionar los prompts solo muestra sus filas.",
 "Ein Prompt ist eine geführte Aufgabe, die Sie selbst aus dem Menü Ihres Assistenten starten. Er kostet nichts, solange Sie ihn nicht auswählen, und gibt dem Assistenten dann Schritt-für-Schritt-Anweisungen zur Nutzung der Werkzeuge. Ein von einem anderen Modul veröffentlichter Prompt legt die Worte dieses Moduls in Ihren Assistenten, weshalb Sie jeden einzelnen hier ausschalten können. Ein Prompt wird auch dort zurückgehalten, wo eine Gruppe der Werkzeuge, die er anleitet, ausgeschaltet ist. Jedes Modul, das Prompts veröffentlicht, hat eine Karte: Der Schalter eines anderen Moduls hält alle seine Prompts auf einmal zurück, in beiden Spalten, und Prompts verwalten zeigt nur seine Zeilen."),
"Check the shop connection": (
 "Vérifier la connexion à la boutique",
 "Comprobar la conexión con la tienda",
 "Verbindung zum Shop prüfen"),
"Find an order": (
 "Trouver une commande",
 "Buscar un pedido",
 "Eine Bestellung finden"),
"Change an order status": (
 "Changer le statut des commandes",
 "Cambiar el estado de los pedidos",
 "Den Status von Bestellungen ändern"),
"Manage products": (
 "Gérer les produits",
 "Gestionar los productos",
 "Produkte verwalten"),
"Sales report": (
 "Rapport des ventes",
 "Informe de ventas",
 "Verkaufsbericht"),
"Report the PrestaShop shop's sales over a period: revenue, orders, average basket, best sellers.": (
 "Présenter les ventes de la boutique PrestaShop sur une période : chiffre d'affaires, commandes, panier moyen, meilleures ventes.",
 "Presentar las ventas de la tienda PrestaShop en un periodo: volumen de negocio, pedidos, cesta media, productos más vendidos.",
 "Die Verkäufe des PrestaShop-Shops über einen Zeitraum darstellen: Umsatz, Bestellungen, durchschnittlicher Warenkorb, Bestseller."),
"Period to report on, for example last month": (
 "Période à présenter, par exemple le mois dernier",
 "Periodo del informe, por ejemplo el mes pasado",
 "Berichtszeitraum, zum Beispiel der letzte Monat"),
"List modules": (
 "Lister les modules",
 "Listar los módulos",
 "Module auflisten"),
"Get a module": (
 "Lire un module",
 "Leer un módulo",
 "Ein Modul abrufen"),
"Read the modules of this shop: their version, author and whether they are installed and enabled": (
 "Lire les modules de cette boutique : leur version, leur auteur et s'ils sont installés et activés",
 "Leer los módulos de esta tienda: su versión, su autor y si están instalados y activados",
 "Die Module dieses Shops lesen: ihre Version, ihren Autor und ob sie installiert und aktiviert sind"),
"Install a module": (
 "Installer un module",
 "Instalar un módulo",
 "Ein Modul installieren"),
"Install, enable and disable the modules already present on this shop, which runs their own code": (
 "Installer, activer et désactiver les modules déjà présents sur cette boutique, ce qui exécute leur propre code",
 "Instalar, activar y desactivar los módulos ya presentes en esta tienda, lo que ejecuta su propio código",
 "Die bereits in diesem Shop vorhandenen Module installieren, aktivieren und deaktivieren, wobei ihr eigener Code ausgeführt wird"),
"Upload a module": (
 "Installer un module depuis une archive",
 "Subir un módulo",
 "Ein Modul hochladen"),
"Upgrade a module": (
 "Mettre à niveau un module",
 "Actualizar un módulo",
 "Ein Modul aktualisieren"),
"Upload and install a module archive: its code comes from outside the shop and runs on it with full rights": (
 "Envoyer et installer l'archive d'un module : son code vient de l'extérieur de la boutique et s'y exécute avec tous les droits",
 "Subir e instalar el archivo de un módulo: su código viene de fuera de la tienda y se ejecuta en ella con todos los derechos",
 "Ein Modularchiv hochladen und installieren: sein Code kommt von außerhalb des Shops und läuft darin mit allen Rechten"),
"Enable or disable a module": (
 "Activer ou désactiver un module",
 "Activar o desactivar un módulo",
 "Ein Modul aktivieren oder deaktivieren"),
"Review modules": (
 "Passer en revue les modules",
 "Revisar los módulos",
 "Module überprüfen"),
"See which modules the PrestaShop shop runs, their version and state, and install or switch one when asked.": (
 "Voir quels modules la boutique PrestaShop utilise, leur version et leur état, et en installer ou en basculer un sur demande.",
 "Ver qué módulos usa la tienda PrestaShop, su versión y su estado, e instalar o activar o desactivar uno cuando se pida.",
 "Sehen, welche Module der PrestaShop-Shop nutzt, ihre Version und ihren Status, und auf Wunsch eines installieren oder umschalten."),
"Name of a module": (
 "Nom d'un module",
 "Nombre de un módulo",
 "Name eines Moduls"),
"List main menu entries": (
 "Lister les entrées du menu principal",
 "Listar las entradas del menú principal",
 "Einträge des Hauptmenüs auflisten"),
"List the link blocks": (
 "Lister les blocs de liens",
 "Listar los bloques de enlaces",
 "Blöcke der Linkliste auflisten"),
"Add a link block": (
 "Ajouter un bloc de liens",
 "Añadir un bloque de enlaces",
 "Einen Block der Linkliste hinzufügen"),
"Change a link block": (
 "Modifier un bloc de liens",
 "Modificar un bloque de enlaces",
 "Einen Block der Linkliste ändern"),
"Read the newsletter settings": (
 "Lire les réglages de la newsletter",
 "Leer los ajustes del boletín",
 "Newsletter-Einstellungen lesen"),
"Change the newsletter settings": (
 "Modifier les réglages de la newsletter",
 "Cambiar los ajustes del boletín",
 "Newsletter-Einstellungen ändern"),
"Change the pages a module is hidden on": (
 "Modifier les pages où un module est masqué",
 "Cambiar las páginas en las que se oculta un módulo",
 "Seiten ändern, auf denen ein Modul ausgeblendet ist"),
"Hook a module": (
 "Greffer un module",
 "Enganchar un módulo",
 "Ein Modul einhängen"),
"Unhook a module": (
 "Décrocher un module",
 "Desenganchar un módulo",
 "Ein Modul aushängen"),
"Move a module in a hook": (
 "Déplacer un module dans un point d'accroche",
 "Mover un módulo en un hook",
 "Ein Modul in einem Hook verschieben"),
"Move a link block": (
 "Déplacer un bloc de liens",
 "Mover un bloque de enlaces",
 "Einen Block der Linkliste verschieben"),
"Delete a link block": (
 "Supprimer un bloc de liens",
 "Eliminar un bloque de enlaces",
 "Einen Block der Linkliste löschen"),
"Read the performance settings": (
 "Lire les paramètres de performances",
 "Leer los ajustes de rendimiento",
 "Leistungseinstellungen lesen"),
"Read how this shop runs: its performance settings, cache and debug mode": (
 "Lire le fonctionnement de cette boutique : ses paramètres de performances, son cache et le mode debug",
 "Leer cómo funciona esta tienda: sus ajustes de rendimiento, su caché y el modo de depuración",
 "Lesen, wie dieser Shop läuft: seine Leistungseinstellungen, sein Cache und der Debug-Modus"),
"Clear the cache": (
 "Vider le cache",
 "Vaciar la caché",
 "Cache leeren"),
"Clear the cache of this shop and of every shop of the installation, which slows them until it rebuilds": (
 "Vider le cache de cette boutique et de toutes les boutiques de l'installation, ce qui les ralentit le temps qu'il se reconstruise",
 "Vaciar la caché de esta tienda y de todas las tiendas de la instalación, lo que las ralentiza hasta que se reconstruye",
 "Den Cache dieses Shops und aller Shops der Installation leeren, was sie verlangsamt, bis er neu aufgebaut ist"),
"Cache maintenance": (
 "Maintenance du cache",
 "Mantenimiento de la caché",
 "Cache-Wartung"),
"Check how the PrestaShop shop caches and clear the cache when changes do not show.": (
 "Vérifier comment la boutique PrestaShop met en cache et vider le cache quand les changements ne s'affichent pas.",
 "Comprobar cómo la tienda PrestaShop usa la caché y vaciarla cuando los cambios no se muestran.",
 "Prüfen, wie der PrestaShop-Shop zwischenspeichert, und den Cache leeren, wenn Änderungen nicht erscheinen."),
"Read how the storefront looks: the entries and links of its main menu, its theme, logos and page layouts": (
 "Lire l'apparence de la boutique : les entrées et les liens de son menu principal, son thème, ses logos et la mise en page de ses pages",
 "Leer el aspecto de la tienda: las entradas y los enlaces de su menú principal, su tema, sus logotipos y el diseño de sus páginas",
 "Lesen, wie der Shop aussieht: die Einträge und Links seines Hauptmenüs, sein Theme, seine Logos und das Layout seiner Seiten"),
"Get the theme and page layouts": (
 "Obtenir le thème et la mise en page des pages",
 "Obtener el tema y el diseño de las páginas",
 "Theme und Seitenlayouts abrufen"),
"Get the pages configuration": (
 "Obtenir la configuration des pages",
 "Obtener la configuración de las páginas",
 "Seitenkonfiguration abrufen"),
"Add a main menu entry": (
 "Ajouter une entrée au menu principal",
 "Añadir una entrada al menú principal",
 "Einen Eintrag zum Hauptmenü hinzufügen"),
"Change a main menu custom link": (
 "Modifier un lien personnalisé du menu principal",
 "Modificar un enlace personalizado del menú principal",
 "Einen eigenen Link des Hauptmenüs ändern"),
"Get the custom text block": (
 "Lire le bloc de texte personnalisé",
 "Leer el bloque de texto personalizado",
 "Den benutzerdefinierten Textblock lesen"),
"Change the custom text block": (
 "Modifier le bloc de texte personnalisé",
 "Modificar el bloque de texto personalizado",
 "Den benutzerdefinierten Textblock ändern"),
"Get the social media links": (
 "Lire les liens des réseaux sociaux",
 "Leer los enlaces de redes sociales",
 "Die Links zu sozialen Netzwerken lesen"),
"Change the featured products block": (
 "Modifier le bloc des produits phares",
 "Modificar el bloque de productos destacados",
 "Den Block der empfohlenen Produkte ändern"),
"Get the featured products block": (
 "Lire le bloc des produits phares",
 "Leer el bloque de productos destacados",
 "Den Block der empfohlenen Produkte lesen"),
"Change the new products block": (
 "Modifier le bloc des nouveaux produits",
 "Modificar el bloque de productos nuevos",
 "Den Block der neuen Produkte ändern"),
"Get the new products block": (
 "Lire le bloc des nouveaux produits",
 "Leer el bloque de productos nuevos",
 "Den Block der neuen Produkte lesen"),
"Change the top-sellers block": (
 "Modifier le bloc des meilleures ventes",
 "Modificar el bloque de los más vendidos",
 "Den Block der Bestseller ändern"),
"Change the specials block": (
 "Modifier le bloc des promotions",
 "Modificar el bloque de promociones",
 "Den Block der Sonderangebote ändern"),
"Get the specials block": (
 "Lire le bloc des promotions",
 "Leer el bloque de promociones",
 "Den Block der Sonderangebote lesen"),
"Get the top-sellers block": (
 "Lire le bloc des meilleures ventes",
 "Leer el bloque de los más vendidos",
 "Den Block der Bestseller lesen"),
"Get the home page banner": (
 "Lire la bannière de la page d'accueil",
 "Leer el banner de la página de inicio",
 "Das Banner der Startseite lesen"),
"Show or hide a reassurance block": (
 "Afficher ou masquer un bloc de réassurance",
 "Mostrar u ocultar un bloque de confianza",
 "Einen Vertrauensblock ein- oder ausblenden"),
"Delete a reassurance block": (
 "Supprimer un bloc de réassurance",
 "Eliminar un bloque de confianza",
 "Einen Vertrauensblock löschen"),
"Move a reassurance block": (
 "Déplacer un bloc de réassurance",
 "Mover un bloque de confianza",
 "Einen Vertrauensblock verschieben"),
"Add a reassurance block": (
 "Ajouter un bloc de réassurance",
 "Añadir un bloque de confianza",
 "Einen Vertrauensblock hinzufügen"),
"Change a reassurance block": (
 "Modifier un bloc de réassurance",
 "Cambiar un bloque de confianza",
 "Einen Vertrauensblock ändern"),
"Change the reassurance display": (
 "Modifier l'affichage de la réassurance",
 "Cambiar la visualización de los bloques de confianza",
 "Die Anzeige der Vertrauensblöcke ändern"),
"List the reassurance blocks": (
 "Lister les blocs de réassurance",
 "Listar los bloques de confianza",
 "Die Vertrauensblöcke auflisten"),
"List the home page slides": (
 "Lister les diapositives de la page d'accueil",
 "Listar las diapositivas de la página de inicio",
 "Die Folien der Startseite auflisten"),
"Change the home page banner": (
 "Modifier la bannière de la page d'accueil",
 "Modificar el banner de la página de inicio",
 "Das Banner der Startseite ändern"),
"Change the home page slider settings": (
 "Modifier les réglages du carrousel de la page d'accueil",
 "Modificar los ajustes del carrusel de la página de inicio",
 "Die Einstellungen des Startseiten-Sliders ändern"),
"Enable or disable a home page slide": (
 "Activer ou désactiver une diapositive de la page d'accueil",
 "Activar o desactivar una diapositiva de la página de inicio",
 "Eine Folie der Startseite aktivieren oder deaktivieren"),
"Add a home page slide": (
 "Ajouter une diapositive à la page d'accueil",
 "Añadir una diapositiva a la página de inicio",
 "Der Startseite eine Folie hinzufügen"),
"Change a home page slide": (
 "Modifier une diapositive de la page d'accueil",
 "Modificar una diapositiva de la página de inicio",
 "Eine Folie der Startseite ändern"),
"Move a home page slide": (
 "Déplacer une diapositive de la page d'accueil",
 "Mover una diapositiva de la página de inicio",
 "Eine Folie der Startseite verschieben"),
"Delete a home page slide": (
 "Supprimer une diapositive de la page d'accueil",
 "Eliminar una diapositiva de la página de inicio",
 "Eine Folie der Startseite löschen"),
"Change the social media links": (
 "Modifier les liens des réseaux sociaux",
 "Modificar los enlaces de redes sociales",
 "Die Links zu sozialen Netzwerken ändern"),
"Change how the storefront looks: add entries and custom links to its main menu, change those links, and the layout of its pages": (
 "Modifier l'apparence de la boutique : ajouter des entrées et des liens personnalisés à son menu principal, modifier ces liens, et la mise en page de ses pages",
 "Cambiar el aspecto de la tienda: añadir entradas y enlaces personalizados a su menú principal, modificar esos enlaces, y el diseño de sus páginas",
 "Das Aussehen des Shops ändern: Einträge und eigene Links zu seinem Hauptmenü hinzufügen, diese Links ändern und das Layout seiner Seiten"),
"Change the shop logos": (
 "Modifier les logos de la boutique",
 "Cambiar los logotipos de la tienda",
 "Die Logos des Shops ändern"),
"Create a child theme": (
 "Créer un thème enfant",
 "Crear un tema hijo",
 "Ein Child-Theme erstellen"),
"Duplicate a child theme": (
 "Dupliquer un thème enfant",
 "Duplicar un tema hijo",
 "Ein Child-Theme duplizieren"),
"Export a child theme": (
 "Exporter un thème enfant",
 "Exportar un tema hijo",
 "Ein Child-Theme exportieren"),
"Use a theme": (
 "Utiliser un thème",
 "Usar un tema",
 "Ein Theme verwenden"),
"Change a script of a child theme": (
 "Modifier un script d'un thème enfant",
 "Cambiar un script de un tema hijo",
 "Ein Skript eines Child-Themes ändern"),
"Change the stylesheet of a child theme": (
 "Modifier la feuille de style d'un thème enfant",
 "Cambiar la hoja de estilo de un tema hijo",
 "Das Stylesheet eines Child-Themes ändern"),
"Delete a child theme": (
 "Supprimer un thème enfant",
 "Eliminar un tema hijo",
 "Ein Child-Theme löschen"),
"Read the configuration of a child theme": (
 "Lire la configuration d'un thème enfant",
 "Leer la configuración de un tema hijo",
 "Die Konfiguration eines Child-Themes lesen"),
"Set the modules a child theme hooks": (
 "Définir les modules qu'un thème enfant greffe",
 "Definir los módulos que un tema hijo engancha",
 "Die Module festlegen, die ein Child-Theme einhängt"),
"Set the modules a child theme takes off a hook": (
 "Définir les modules qu'un thème enfant retire d'un hook",
 "Definir los módulos que un tema hijo quita de un hook",
 "Die Module festlegen, die ein Child-Theme von einem Hook entfernt"),
"Set a hook a child theme creates": (
 "Définir un hook créé par un thème enfant",
 "Definir un hook que crea un tema hijo",
 "Einen Hook festlegen, den ein Child-Theme erstellt"),
"Set a layout a child theme offers": (
 "Définir une mise en page proposée par un thème enfant",
 "Definir un diseño de página que ofrece un tema hijo",
 "Ein Seitenlayout festlegen, das ein Child-Theme anbietet"),
"Set an image size of a child theme": (
 "Définir une taille d'image d'un thème enfant",
 "Definir un tamaño de imagen de un tema hijo",
 "Eine Bildgröße eines Child-Themes festlegen"),
"Create an image size": (
 "Créer une taille d'image",
 "Crear un tamaño de imagen",
 "Eine Bildgröße erstellen"),
"Change an image size": (
 "Modifier une taille d'image",
 "Modificar un tamaño de imagen",
 "Eine Bildgröße ändern"),
"Delete an image size": (
 "Supprimer une taille d'image",
 "Eliminar un tamaño de imagen",
 "Eine Bildgröße löschen"),
"Read the image settings": (
 "Lire les réglages des images",
 "Leer los ajustes de las imágenes",
 "Die Bildeinstellungen lesen"),
"Change the image settings": (
 "Modifier les réglages des images",
 "Modificar los ajustes de las imágenes",
 "Die Bildeinstellungen ändern"),
"Regenerate the thumbnails": (
 "Régénérer les miniatures",
 "Regenerar las miniaturas",
 "Die Miniaturansichten neu erzeugen"),
"List the image sizes": (
 "Lister les tailles d'image",
 "Listar los tamaños de imagen",
 "Die Bildgrößen auflisten"),
"Set the display settings of a child theme": (
 "Définir les réglages d'affichage d'un thème enfant",
 "Definir los ajustes de visualización de un tema hijo",
 "Die Anzeigeeinstellungen eines Child-Themes festlegen"),
"Set the modules a child theme enables": (
 "Définir les modules qu'un thème enfant active",
 "Definir los módulos que un tema hijo activa",
 "Die Module festlegen, die ein Child-Theme aktiviert"),
"Read the scripts of a child theme": (
 "Lire les scripts d'un thème enfant",
 "Leer los scripts de un tema hijo",
 "Die Skripte eines Child-Themes lesen"),
"Read the stylesheet of a child theme": (
 "Lire la feuille de style d'un thème enfant",
 "Leer la hoja de estilo de un tema hijo",
 "Das Stylesheet eines Child-Themes lesen"),
"Change the layout of a page": (
 "Modifier la mise en page d'une page",
 "Cambiar el diseño de una página",
 "Das Layout einer Seite ändern"),
"Storefront menu and layout": (
 "Menu et mise en page de la boutique",
 "Menú y diseño de la tienda",
 "Menü und Layout des Shops"),
"Read and change the main menu of the PrestaShop storefront and the page layouts of its theme.": (
 "Lire et modifier le menu principal de la boutique PrestaShop et la mise en page des pages de son thème.",
 "Leer y cambiar el menú principal de la tienda PrestaShop y el diseño de las páginas de su tema.",
 "Das Hauptmenü des PrestaShop-Shops und das Seitenlayout seines Themes lesen und ändern."),
"Read content pages": (
 "Lire les pages de contenu",
 "Leer las páginas de contenido",
 "Inhaltsseiten lesen"),
"List, read and change the CMS pages of the PrestaShop shop.": (
 "Lister, lire et modifier les pages CMS de la boutique PrestaShop.",
 "Listar, leer y modificar las páginas CMS de la tienda PrestaShop.",
 "Die CMS-Seiten des PrestaShop-Shops auflisten, lesen und ändern."),
"Title of a page": (
 "Titre d'une page",
 "Título de una página",
 "Titel einer Seite"),
"Check and adjust stock": (
 "Vérifier et ajuster le stock",
 "Comprobar y ajustar el stock",
 "Bestand prüfen und anpassen"),
"Find a customer": (
 "Trouver un client",
 "Buscar un cliente",
 "Einen Kunden finden"),
"Check that the connection to the PrestaShop shop works, and report what it reached - which shop, which account, which language and currency the answers are in.": (
 "Vérifier que la connexion à la boutique PrestaShop fonctionne, et indiquer ce qu'elle atteint : quelle boutique, quel compte, dans quelle langue et quelle devise arrivent les réponses.",
 "Comprobar que la conexión con la tienda PrestaShop funciona e indicar a qué llega: qué tienda, qué cuenta, en qué idioma y moneda llegan las respuestas.",
 "Prüfen, ob die Verbindung zum PrestaShop-Shop funktioniert, und melden, was sie erreicht: welcher Shop, welches Konto, in welcher Sprache und Währung die Antworten kommen."),
"Find orders in the PrestaShop shop and read one in full - search by reference, customer, date, status or amount, then open the order that matters.": (
 "Trouver des commandes dans la boutique PrestaShop et en lire une en entier : chercher par référence, client, date, statut ou montant, puis ouvrir la commande qui compte.",
 "Buscar pedidos en la tienda PrestaShop y leer uno completo: buscar por referencia, cliente, fecha, estado o importe, y abrir el pedido que importa.",
 "Bestellungen im PrestaShop-Shop finden und eine vollständig lesen: nach Referenz, Kunde, Datum, Status oder Betrag suchen und dann die relevante Bestellung öffnen."),
"Change the status of an order in the PrestaShop shop, one order at a time, with the checks that keep a customer from being emailed twice.": (
 "Changer le statut d'une commande dans la boutique PrestaShop, une commande à la fois, avec les vérifications qui évitent d'envoyer deux fois un e-mail au client.",
 "Cambiar el estado de un pedido en la tienda PrestaShop, un pedido cada vez, con las comprobaciones que evitan enviar dos veces un correo al cliente.",
 "Den Status einer Bestellung im PrestaShop-Shop ändern, eine Bestellung nach der anderen, mit den Prüfungen, die verhindern, dass ein Kunde zweimal eine E-Mail erhält."),
"Find, read and change products and categories in the PrestaShop shop, one at a time, without guessing an identifier.": (
 "Trouver, lire et modifier les produits et les catégories de la boutique PrestaShop, un à la fois, sans deviner d'identifiant.",
 "Buscar, leer y modificar los productos y las categorías de la tienda PrestaShop, uno cada vez, sin adivinar ningún identificador.",
 "Produkte und Kategorien im PrestaShop-Shop finden, lesen und ändern, eins nach dem anderen, ohne eine Kennung zu erraten."),
"See what runs low in the PrestaShop shop and set quantities, one product or combination at a time.": (
 "Voir ce qui manque dans la boutique PrestaShop et régler les quantités, un produit ou une déclinaison à la fois.",
 "Ver lo que escasea en la tienda PrestaShop y ajustar las cantidades, un producto o una combinación cada vez.",
 "Sehen, was im PrestaShop-Shop knapp wird, und Mengen festlegen, ein Produkt oder eine Kombination nach der anderen."),
"Find a customer of the PrestaShop shop, read their account and orders, and update it when asked.": (
 "Trouver un client de la boutique PrestaShop, lire son compte et ses commandes, et le modifier sur demande.",
 "Buscar un cliente de la tienda PrestaShop, leer su cuenta y sus pedidos, y modificarla cuando se pida.",
 "Einen Kunden des PrestaShop-Shops finden, sein Konto und seine Bestellungen lesen und es auf Anfrage ändern."),
"Order reference, number or customer name": (
 "Référence, numéro de commande ou nom du client",
 "Referencia, número de pedido o nombre del cliente",
 "Bestellreferenz, -nummer oder Kundenname"),
"Reference or number of the order": (
 "Référence ou numéro de la commande",
 "Referencia o número del pedido",
 "Referenz oder Nummer der Bestellung"),
"Status to set": (
 "Statut à appliquer",
 "Estado que aplicar",
 "Zu setzender Status"),
"Name, reference or EAN13 of a product": (
 "Nom, référence ou EAN13 d'un produit",
 "Nombre, referencia o EAN13 de un producto",
 "Name, Referenz oder EAN13 eines Produkts"),
"Quantity at or under which a product counts as low": (
 "Quantité à partir de laquelle un produit est considéré en stock bas",
 "Cantidad a partir de la cual un producto se considera con stock bajo",
 "Menge, ab der ein Produkt als knapp gilt"),
"Name, email or company of the customer": (
 "Nom, e-mail ou société du client",
 "Nombre, correo electrónico o empresa del cliente",
 "Name, E-Mail oder Firma des Kunden"),
"Send a file to your assistant": (
 "Envoyer un fichier à votre assistant",
 "Enviar un archivo a su asistente",
 "Eine Datei an Ihren Assistenten senden"),
"Your assistant is asking for a file. It is sent straight to your shop - the assistant never sees it.": (
 "Votre assistant demande un fichier. Il part directement vers votre boutique - l'assistant ne le voit jamais.",
 "Su asistente pide un archivo. Se envía directamente a su tienda: el asistente nunca lo ve.",
 "Ihr Assistent fragt nach einer Datei. Sie geht direkt an Ihren Shop - der Assistent sieht sie nie."),
"What for": (
 "À quoi ça sert",
 "Para qué",
 "Wofür"),
"Asked by": (
 "Demandé par",
 "Solicitado por",
 "Angefordert von"),
"Accepted": (
 "Acceptés",
 "Aceptados",
 "Zulässig"),
"up to %count% MB": (
 "jusqu'à %count% Mo",
 "hasta %count% MB",
 "bis zu %count% MB"),
"One file, once. The request is dropped after fifteen minutes.": (
 "Un fichier, une fois. La demande est abandonnée au bout de quinze minutes.",
 "Un archivo, una vez. La solicitud se descarta al cabo de quince minutos.",
 "Eine Datei, einmal. Die Anfrage verfällt nach fünfzehn Minuten."),
"Send nothing": (
 "N'envoyer aucun fichier",
 "No enviar nada",
 "Nichts senden"),
"Send this file": (
 "Envoyer ce fichier",
 "Enviar este archivo",
 "Diese Datei senden"),
"File received": (
 "Fichier reçu",
 "Archivo recibido",
 "Datei empfangen"),
"This link has expired. Ask the assistant for the document again.": (
 "Ce lien a expiré. Redemandez le document à l'assistant.",
 "Este enlace ha caducado. Vuelva a pedir el documento al asistente.",
 "Dieser Link ist abgelaufen. Fragen Sie den Assistenten erneut nach dem Dokument."),
"This link was made for another employee.": (
 "Ce lien a été créé pour un autre employé.",
 "Este enlace se ha creado para otro empleado.",
 "Dieser Link wurde für einen anderen Mitarbeiter erstellt."),
"You do not have permission to view this.": (
 "Vous n'avez pas la permission de voir ceci.",
 "No tiene permiso para ver esto.",
 "Sie haben keine Berechtigung, dies anzusehen."),
"This document no longer exists.": (
 "Ce document n'existe plus.",
 "Este documento ya no existe.",
 "Dieses Dokument existiert nicht mehr."),
"The file has been received. Go back to your assistant and let it carry on.": (
 "Le fichier a bien été reçu. Retournez dans votre assistant et laissez-le continuer.",
 "El archivo se ha recibido. Vuelva a su asistente y deje que continúe.",
 "Die Datei wurde empfangen. Kehren Sie zu Ihrem Assistenten zurück und lassen Sie ihn weitermachen."),
"Nothing was sent": (
 "Rien n'a été envoyé",
 "No se ha enviado nada",
 "Es wurde nichts gesendet"),
"No file was sent. Go back to your assistant and tell it you would rather not.": (
 "Aucun fichier n'a été envoyé. Retournez dans votre assistant et dites-lui que vous préférez ne pas le faire.",
 "No se ha enviado ningún archivo. Vuelva a su asistente y dígale que prefiere no hacerlo.",
 "Es wurde keine Datei gesendet. Kehren Sie zu Ihrem Assistenten zurück und sagen Sie ihm, dass Sie es lieber nicht möchten."),
"Nothing to send": (
 "Rien à envoyer",
 "Nada que enviar",
 "Nichts zu senden"),
"This request has expired, has already been answered, or was not meant for your account. Ask your assistant again.": (
 "Cette demande a expiré, a déjà reçu une réponse, ou ne s'adressait pas à votre compte. Redemandez à votre assistant.",
 "Esta solicitud ha caducado, ya ha sido respondida o no iba dirigida a su cuenta. Pídaselo de nuevo a su asistente.",
 "Diese Anfrage ist abgelaufen, wurde bereits beantwortet oder war nicht für Ihr Konto bestimmt. Fragen Sie Ihren Assistenten erneut."),
"No file arrived. Choose one and send it again.": (
 "Aucun fichier n'est arrivé. Choisissez-en un et renvoyez-le.",
 "No ha llegado ningún archivo. Elija uno y envíelo de nuevo.",
 "Es ist keine Datei angekommen. Wählen Sie eine aus und senden Sie sie erneut."),
"That file is too large.": (
 "Ce fichier est trop volumineux.",
 "Ese archivo es demasiado grande.",
 "Diese Datei ist zu groß."),
"That file is not one of the accepted kinds.": (
 "Ce fichier ne fait pas partie des types acceptés.",
 "Ese archivo no es de los tipos aceptados.",
 "Diese Datei gehört nicht zu den zulässigen Arten."),
"The file could not be stored. Check that the shop can write inside its modules folder.": (
 "Le fichier n'a pas pu être enregistré. Vérifiez que la boutique peut écrire dans son dossier modules.",
 "El archivo no se ha podido guardar. Compruebe que la tienda puede escribir en su carpeta de módulos.",
 "Die Datei konnte nicht gespeichert werden. Prüfen Sie, ob der Shop in seinen Modulordner schreiben kann."),

"Send files to your assistant": (
 "Envoyer des fichiers à votre assistant",
 "Enviar archivos a su asistente",
 "Dateien an Ihren Assistenten senden"),
"up to %count% files": (
 "jusqu'à %count% fichiers",
 "hasta %count% archivos",
 "bis zu %count% Dateien"),
"%size% each": ("%size% chacun", "%size% cada uno", "je %size%"),
"Already sent": ("Déjà envoyés", "Ya enviados", "Bereits gesendet"),
"Remove": ("Retirer", "Quitar", "Entfernen"),
"Add this file": ("Ajouter ce fichier", "Añadir este archivo", "Diese Datei hinzufügen"),
"You have sent everything that was asked for.": (
 "Vous avez envoyé tout ce qui était demandé.",
 "Ha enviado todo lo que se pedía.",
 "Sie haben alles gesendet, was angefordert wurde."),
"The request is dropped after fifteen minutes, and each file can only be collected once.": (
 "La demande est abandonnée au bout de quinze minutes, et chaque fichier ne peut être récupéré qu'une fois.",
 "La solicitud se descarta al cabo de quince minutos, y cada archivo solo puede recogerse una vez.",
 "Die Anfrage verfällt nach fünfzehn Minuten, und jede Datei kann nur einmal abgeholt werden."),
"You have already sent as many files as were asked for.": (
 "Vous avez déjà envoyé autant de fichiers qu'il en était demandé.",
 "Ya ha enviado tantos archivos como se pedían.",
 "Sie haben bereits so viele Dateien gesendet, wie angefordert wurden."),

"Drop your files here, or click to choose them": (
 "Déposez vos fichiers ici, ou cliquez pour les choisir",
 "Suelte sus archivos aquí, o haga clic para elegirlos",
 "Dateien hier ablegen, oder klicken zum Auswählen"),
"Drop your file here, or click to choose it": (
 "Déposez votre fichier ici, ou cliquez pour le choisir",
 "Suelte su archivo aquí, o haga clic para elegirlo",
 "Datei hier ablegen, oder klicken zum Auswählen"),
"%count% more can still be sent": (
 "encore %count% possibles",
 "aún se pueden enviar %count%",
 "noch %count% möglich"),
"Send": ("Envoyer", "Enviar", "Senden"),
"%count% files were not accepted.": (
 "%count% fichiers n'ont pas été acceptés.",
 "%count% archivos no se han aceptado.",
 "%count% Dateien wurden nicht angenommen."),

"Everything together was too large to send at once. Send fewer files at a time.": (
 "L'ensemble était trop volumineux pour partir d'un coup. Envoyez moins de fichiers à la fois.",
 "El conjunto era demasiado grande para enviarlo de una vez. Envíe menos archivos cada vez.",
 "Alles zusammen war zu groß für einen Versand. Senden Sie weniger Dateien auf einmal."),

"Configuration": (
 "Configuration",
 "Configuración",
 "Konfiguration"),
"Tools and prompts": (
 "Outils et prompts",
 "Herramientas y prompts",
 "Tools und Prompts"),
"OAuth 2.1: every connection is approved by an employee, and an assistant never gets more rights than that employee.": (
 "OAuth 2.1 : chaque connexion est validée par un employé, et un assistant n'obtient jamais plus de droits que cet employé.",
 "OAuth 2.1: cada conexión la aprueba un empleado, y un asistente nunca obtiene más derechos que ese empleado.",
 "OAuth 2.1: Jede Verbindung wird von einem Mitarbeiter freigegeben, und ein Assistent erhält nie mehr Rechte als dieser Mitarbeiter."),
"Meet our contributors": (
 "Découvrez nos contributeurs",
 "Conozca a nuestros colaboradores",
 "Unsere Mitwirkenden"),
"Everyone who helped build this module, as GitHub counts the commits of the published code.": (
 "Toutes les personnes qui ont contribué à ce module, d'après le décompte des commits du code publié sur GitHub.",
 "Todas las personas que han contribuido a este módulo, según el recuento de commits del código publicado en GitHub.",
 "Alle, die an diesem Modul mitgewirkt haben, gezählt nach den Commits des veröffentlichten Codes auf GitHub."),
"1 contribution": (
 "1 contribution",
 "1 contribución",
 "1 Beitrag"),
"%count% contributions": (
 "%count% contributions",
 "%count% contribuciones",
 "%count% Beiträge"),
"%percent%% of the commits": (
 "%percent% % des commits",
 "%percent% % de los commits",
 "%percent% % der Commits"),
"Become a contributor": (
 "Devenir contributeur",
 "Hazte colaborador",
 "Mitwirken"),
"Top contributor": (
 "Top contributeur",
 "Principal colaborador",
 "Top-Mitwirkender"),
"See all contributors": (
 "Voir tous les contributeurs",
 "Ver todos los colaboradores",
 "Alle Mitwirkenden ansehen"),
"Contributors %from% to %to% of %total%": (
 "Contributeurs %from% à %to% sur %total%",
 "Colaboradores %from% a %to% de %total%",
 "Mitwirkende %from% bis %to% von %total%"),
"Source code": (
 "Code source",
 "Código fuente",
 "Quellcode"),
"Help and updates": (
 "Aide et mises à jour",
 "Ayuda y actualizaciones",
 "Hilfe und Updates"),
"Updates": (
 "Mises à jour",
 "Actualizaciones",
 "Updates"),
"Installed version": (
 "Version installée",
 "Versión instalada",
 "Installierte Version"),
"Latest version": (
 "Dernière version",
 "Última versión",
 "Neueste Version"),
"Unknown: novalo.fr could not be reached.": (
 "Inconnue : novalo.fr n'a pas pu être joint.",
 "Desconocida: no se ha podido contactar con novalo.fr.",
 "Unbekannt: novalo.fr war nicht erreichbar."),
"Checked on %date%": (
 "Vérifié le %date%",
 "Comprobado el %date%",
 "Geprüft am %date%"),
"Check for new versions": (
 "Rechercher les nouvelles versions",
 "Buscar nuevas versiones",
 "Nach neuen Versionen suchen"),
"Once a day, while you have this page open, the module asks novalo.fr for the latest published version, the contributors and our other modules. Nothing is downloaded or installed without you. Switched off, nothing is asked of novalo.fr.": (
 "Une fois par jour, lorsque vous ouvrez cette page, le module demande à novalo.fr la dernière version publiée, les contributeurs et nos autres modules. Rien n'est téléchargé ni installé sans vous. Désactivé, rien n'est demandé à novalo.fr.",
 "Una vez al día, mientras tiene esta página abierta, el módulo consulta a novalo.fr la última versión publicada, los colaboradores y nuestros otros módulos. No se descarga ni se instala nada sin usted. Desactivado, no se consulta nada a novalo.fr.",
 "Einmal am Tag, während Sie diese Seite geöffnet haben, fragt das Modul novalo.fr nach der neuesten veröffentlichten Version, den Mitwirkenden und unseren anderen Modulen. Ohne Sie wird nichts heruntergeladen oder installiert. Ausgeschaltet wird novalo.fr nichts gefragt."),
"Check now": (
 "Vérifier maintenant",
 "Comprobar ahora",
 "Jetzt prüfen"),
"Version %version% is available.": (
 "La version %version% est disponible.",
 "La versión %version% está disponible.",
 "Version %version% ist verfügbar."),
"What is new:": (
 "Les nouveautés :",
 "Novedades:",
 "Neuerungen:"),
"and %count% more": (
 "et %count% autres",
 "y %count% más",
 "und %count% weitere"),
"Download the zip": (
 "Télécharger le zip",
 "Descargar el zip",
 "Zip herunterladen"),
"Full release notes": (
 "Notes de version complètes",
 "Notas de la versión completas",
 "Vollständige Versionshinweise"),
"See what is new": (
 "Voir les nouveautés",
 "Ver las novedades",
 "Neuerungen ansehen"),
"To update, open Modules > Module Manager, click Upload a module and drop the zip. PrestaShop replaces the module in place and keeps your settings and connected assistants.": (
 "Pour mettre à jour, ouvrez Modules > Gestionnaire de modules, cliquez sur Installer un module et déposez le zip. PrestaShop remplace le module sur place et conserve vos réglages et vos assistants connectés.",
 "Para actualizar, abra Módulos > Gestor de módulos, haga clic en Subir un módulo y suelte el zip. PrestaShop sustituye el módulo en su sitio y conserva sus ajustes y sus asistentes conectados.",
 "Zum Aktualisieren öffnen Sie Module > Modul-Manager, klicken auf Modul hochladen und legen die Zip-Datei ab. PrestaShop ersetzt das Modul an Ort und Stelle und behält Ihre Einstellungen und verbundenen Assistenten."),
"The update of the module could not be finished. Open Modules > Module Manager > Updates and click Update. If the message comes back, the reason is in Advanced Parameters > Logs.": (
 "La mise à jour du module n'a pas pu se terminer. Ouvrez Modules > Gestionnaire de modules > Mises à jour et cliquez sur Mettre à jour. Si le message revient, la raison est dans Paramètres avancés > Logs.",
 "La actualización del módulo no se ha podido terminar. Abra Módulos > Gestor de módulos > Actualizaciones y haga clic en Actualizar. Si el mensaje vuelve, el motivo está en Parámetros avanzados > Registros.",
 "Die Aktualisierung des Moduls konnte nicht abgeschlossen werden. Öffnen Sie Module > Modul-Manager > Updates und klicken Sie auf Aktualisieren. Erscheint die Meldung erneut, steht der Grund unter Erweiterte Einstellungen > Logs."),
"You have the latest version.": (
 "Vous avez la dernière version.",
 "Tiene la última versión.",
 "Sie haben die neueste Version."),
"novalo.fr could not be reached. Try again later.": (
 "novalo.fr n'a pas pu être joint. Réessayez plus tard.",
 "No se ha podido contactar con novalo.fr. Inténtelo más tarde.",
 "novalo.fr war nicht erreichbar. Versuchen Sie es später erneut."),
"Our other modules": ("Nos autres modules", "Nuestros otros módulos", "Unsere anderen Module"),
"Available on PrestaShop Addons": ("Disponibles sur PrestaShop Addons", "Disponibles en PrestaShop Addons", "Erhältlich auf PrestaShop Addons"),
"See on Addons": ("Voir sur Addons", "Ver en Addons", "Auf Addons ansehen"),
"PrestaShop %min% to %max%": ("PrestaShop %min% à %max%", "PrestaShop %min% a %max%", "PrestaShop %min% bis %max%"),
"PrestaShop %min% and later": ("PrestaShop %min% et suivantes", "PrestaShop %min% y posteriores", "PrestaShop %min% und neuer"),
"PrestaShop up to %max%": ("PrestaShop jusqu'à %max%", "PrestaShop hasta %max%", "PrestaShop bis %max%"),
"Ask a question": ("Poser une question", "Hacer una pregunta", "Eine Frage stellen"),
"Built-in assistant": (
 "Assistant intégré",
 "Asistente integrado",
 "Integrierter Assistent"),
"Acts with your rights and asks before any change": (
 "Agit avec vos droits et demande avant toute modification",
 "Actúa con sus derechos y pregunta antes de cualquier cambio",
 "Handelt mit Ihren Rechten und fragt vor jeder Änderung"),
"Open the built-in assistant": (
 "Ouvrir l'assistant intégré",
 "Abrir el asistente integrado",
 "Integrierten Assistenten öffnen"),
"Close": (
 "Fermer",
 "Cerrar",
 "Schließen"),
"Module settings": (
 "Réglages du module",
 "Ajustes del módulo",
 "Moduleinstellungen"),
"Memory": (
 "Mémoire",
 "Memoria",
 "Gedächtnis"),
"Off": (
 "Désactivée",
 "Desactivada",
 "Aus"),
"Voyage key": (
 "Clé Voyage",
 "Clave de Voyage",
 "Voyage-Schlüssel"),
"Embeddings provider": (
 "Fournisseur d'embeddings",
 "Proveedor de embeddings",
 "Embeddings-Anbieter"),
"special provider for the memory": (
 "fournisseur spécial pour la mémoire",
 "proveedor especial para la memoria",
 "Spezialanbieter für das Gedächtnis"),
"Get a key at": (
 "Obtenez une clé sur",
 "Obtenga una clave en",
 "Holen Sie sich einen Schlüssel unter"),
"Stored encrypted. Leave empty to keep the saved one.": (
 "Stockée chiffrée. Laissez vide pour garder celle enregistrée.",
 "Almacenada cifrada. Deje vacío para conservar la guardada.",
 "Verschlüsselt gespeichert. Leer lassen, um den gespeicherten zu behalten."),
"A key is saved. Leave empty to keep it.": (
 "Une clé est enregistrée. Laissez vide pour la garder.",
 "Hay una clave guardada. Deje vacío para conservarla.",
 "Ein Schlüssel ist gespeichert. Leer lassen, um ihn zu behalten."),
"Dictate your message": (
 "Dicter votre message",
 "Dictar su mensaje",
 "Nachricht diktieren"),
"Stop dictating": (
 "Arrêter la dictée",
 "Detener el dictado",
 "Diktat beenden"),
"Write your message...": (
 "Écrivez votre message…",
 "Escriba su mensaje…",
 "Schreiben Sie Ihre Nachricht…"),
"What can I do for the shop?": (
 "Que puis-je faire pour la boutique ?",
 "¿Qué puedo hacer por la tienda?",
 "Was kann ich für den Shop tun?"),
"Where shall we start?": (
 "Par où commencer ?",
 "¿Por dónde empezamos?",
 "Womit fangen wir an?"),
"How can I help you?": (
 "Comment puis-je vous aider ?",
 "¿En qué puedo ayudarle?",
 "Wie kann ich Ihnen helfen?"),
"Shall we start a new adventure?": (
 "Alors, on se lance dans une nouvelle aventure ?",
 "¿Empezamos una nueva aventura?",
 "Starten wir ein neues Abenteuer?"),
"Your shop is waiting for your instructions.": (
 "Votre boutique attend vos instructions.",
 "Su tienda espera sus instrucciones.",
 "Ihr Shop wartet auf Ihre Anweisungen."),
"What are we working on?": (
 "Sur quoi travaille-t-on ?",
 "¿En qué trabajamos?",
 "Woran arbeiten wir?"),
"New conversation": (
 "Nouvelle conversation",
 "Nueva conversación",
 "Neues Gespräch"),
"Conversations": (
 "Conversations",
 "Conversaciones",
 "Gespräche"),
"Delete this conversation": (
 "Supprimer cette conversation",
 "Eliminar esta conversación",
 "Dieses Gespräch löschen"),
"Confirmation requested": (
 "Confirmation demandée",
 "Confirmación solicitada",
 "Bestätigung erforderlich"),
"Add files or a prompt": (
 "Ajouter des fichiers ou un prompt",
 "Añadir archivos o un prompt",
 "Dateien oder einen Prompt hinzufügen"),
"Add files": (
 "Ajouter des fichiers",
 "Añadir archivos",
 "Dateien hinzufügen"),
"Images, PDF and text": (
 "Images, PDF et texte",
 "Imágenes, PDF y texto",
 "Bilder, PDF und Text"),
"Prompts": (
 "Prompts",
 "Prompts",
 "Prompts"),
"To get started": (
 "Pour commencer",
 "Para empezar",
 "Zum Einstieg"),
"1 change": (
 "1 modification",
 "1 cambio",
 "1 Änderung"),
"%count% changes": (
 "%count% modifications",
 "%count% cambios",
 "%count% Änderungen"),
"See the technical data": (
 "Voir les données techniques",
 "Ver los datos técnicos",
 "Technische Daten anzeigen"),
"Waiting for your answer...": (
 "En attente de votre réponse...",
 "Esperando su respuesta...",
 "Wartet auf Ihre Antwort..."),
"Search a conversation": (
 "Rechercher une conversation",
 "Buscar una conversación",
 "Eine Unterhaltung suchen"),
"No conversation found": (
 "Aucune conversation trouvée",
 "No se ha encontrado ninguna conversación",
 "Keine Unterhaltung gefunden"),
"Today": (
 "Aujourd'hui",
 "Hoy",
 "Heute"),
"Yesterday": (
 "Hier",
 "Ayer",
 "Gestern"),
"Earlier": (
 "Plus ancien",
 "Anteriores",
 "Älter"),
"Copy the answer": (
 "Copier la réponse",
 "Copiar la respuesta",
 "Antwort kopieren"),
"Choose the assistant": (
 "Choisir l'assistant",
 "Elegir el asistente",
 "Assistenten wählen"),
"The assistant is still finishing its previous step. Try again in a few minutes.": (
 "L'assistant termine encore son étape précédente. Réessayez dans quelques minutes.",
 "El asistente aún está terminando su paso anterior. Inténtelo de nuevo en unos minutos.",
 "Der Assistent schließt noch seinen vorherigen Schritt ab. Versuchen Sie es in ein paar Minuten erneut."),
"Cogitating...": (
 "Cogitating...",
 "Cogitating...",
 "Cogitating..."),
"Thinking...": (
 "Réflexion...",
 "Pensando...",
 "Überlege..."),
"Looking it up...": (
 "Recherche...",
 "Buscando...",
 "Suche..."),
"Checking...": (
 "Vérification...",
 "Comprobando...",
 "Prüfe..."),
"Writing...": (
 "Rédaction...",
 "Redactando...",
 "Schreibe..."),
"Which shop are we working on?": (
 "Sur quelle boutique travaille-t-on ?",
 "¿En qué tienda trabajamos?",
 "An welchem Shop arbeiten wir?"),
"The conversation stays tied to the shop you pick.": (
 "La conversation restera liée à la boutique choisie.",
 "La conversación quedará vinculada a la tienda elegida.",
 "Die Unterhaltung bleibt an den gewählten Shop gebunden."),
"Choose a shop to start": (
 "Choisissez une boutique pour commencer",
 "Elija una tienda para empezar",
 "Wählen Sie einen Shop, um zu beginnen"),
"This conversation is for the shop %shop%": (
 "Cette conversation est pour la boutique %shop%",
 "Esta conversación es para la tienda %shop%",
 "Diese Unterhaltung gilt für den Shop %shop%"),
"The assistants inherited from above were copied to this level, where they can now be changed.": (
 "Les assistants hérités du niveau supérieur ont été copiés à ce niveau, où ils peuvent maintenant être modifiés.",
 "Los asistentes heredados del nivel superior se han copiado a este nivel, donde ahora se pueden modificar.",
 "Die von der höheren Ebene geerbten Assistenten wurden auf diese Ebene kopiert und können hier nun geändert werden."),
"The assistants could not be copied to this level. Try again, or add them here by hand.": (
 "Les assistants n'ont pas pu être copiés à ce niveau. Réessayez, ou ajoutez-les ici à la main.",
 "No se han podido copiar los asistentes a este nivel. Inténtelo de nuevo o añádalos aquí manualmente.",
 "Die Assistenten konnten nicht auf diese Ebene kopiert werden. Versuchen Sie es erneut oder fügen Sie sie hier von Hand hinzu."),
"This level uses the assistants inherited from above again.": (
 "Ce niveau utilise de nouveau les assistants hérités du niveau supérieur.",
 "Este nivel vuelve a usar los asistentes heredados del nivel superior.",
 "Diese Ebene verwendet wieder die von der höheren Ebene geerbten Assistenten."),
"Use the assistants inherited from above again? The assistants of this level are removed.": (
 "Utiliser de nouveau les assistants hérités du niveau supérieur ? Les assistants de ce niveau seront supprimés.",
 "¿Volver a usar los asistentes heredados del nivel superior? Se eliminarán los asistentes de este nivel.",
 "Wieder die von der höheren Ebene geerbten Assistenten verwenden? Die Assistenten dieser Ebene werden entfernt."),
"This month: %tokens% tokens": (
 "Ce mois : %tokens% tokens",
 "Este mes: %tokens% tokens",
 "Diesen Monat: %tokens% Tokens"),
"This month: %tokens% of %cap% tokens": (
 "Ce mois : %tokens% sur %cap% tokens",
 "Este mes: %tokens% de %cap% tokens",
 "Diesen Monat: %tokens% von %cap% Tokens"),
"about %cost%, estimated": (
 "environ %cost%, estimation",
 "unos %cost%, estimación",
 "etwa %cost%, geschätzt"),
"The monthly token cap is reached. Raise it in the module settings to keep chatting.": (
 "Le plafond mensuel de tokens est atteint. Relevez-le dans les réglages du module pour continuer.",
 "Se ha alcanzado el límite mensual de tokens. Auméntelo en los ajustes del módulo para seguir.",
 "Das monatliche Token-Limit ist erreicht. Erhöhen Sie es in den Moduleinstellungen, um weiterzuchatten."),
"This assistant used its monthly tokens. Raise its cap in the module settings, or pick another assistant.": (
 "Cet assistant a utilisé ses tokens du mois. Relevez son plafond dans les réglages du module, ou choisissez un autre assistant.",
 "Este asistente ha usado sus tokens del mes. Aumente su límite en los ajustes del módulo o elija otro asistente.",
 "Dieser Assistent hat seine Tokens für den Monat verbraucht. Erhöhen Sie sein Limit in den Moduleinstellungen oder wählen Sie einen anderen Assistenten."),
"Monthly cap for this assistant": (
 "Plafond mensuel de cet assistant",
 "Límite mensual de este asistente",
 "Monatliches Limit dieses Assistenten"),
"tokens": (
 "tokens",
 "tokens",
 "Tokens"),
"Tokens it may use in a month, counted on each shop. A powerful model deserves a lower cap than an economy one. 0 for no cap of its own.": (
 "Tokens qu'il peut utiliser dans le mois, comptés sur chaque boutique. Un modèle puissant mérite un plafond plus bas qu'un modèle économique. 0 pour aucun plafond propre.",
 "Tokens que puede usar en un mes, contados en cada tienda. Un modelo potente merece un límite más bajo que uno económico. 0 para ningún límite propio.",
 "Tokens, die er in einem Monat verwenden darf, je Shop gezählt. Ein leistungsstarkes Modell verdient ein niedrigeres Limit als ein sparsames. 0 für kein eigenes Limit."),
"about": (
 "environ",
 "unos",
 "etwa"),
"This month: %tokens% tokens, counted exactly as the providers report them. The chat stops when the cap is reached, on each shop. 0 for no cap.": (
 "Ce mois : %tokens% tokens, comptés exactement comme les fournisseurs les déclarent. Le chat s'arrête quand le plafond est atteint, sur chaque boutique. 0 pour aucun plafond.",
 "Este mes: %tokens% tokens, contados exactamente como los declaran los proveedores. El chat se detiene al alcanzar el límite, en cada tienda. 0 para ningún límite.",
 "Diesen Monat: %tokens% Tokens, genau so gezählt, wie die Anbieter sie melden. Der Chat stoppt, wenn das Limit erreicht ist, je Shop. 0 für kein Limit."),
"Of these, %cached% were read back from the provider's cache, which bills them for less.": (
 "Dont %cached% relus depuis le cache du fournisseur, qui les facture moins cher.",
 "De ellos, %cached% se releyeron desde la caché del proveedor, que los factura más baratos.",
 "Davon wurden %cached% aus dem Cache des Anbieters gelesen, der sie günstiger berechnet."),
"About $%spent%, estimated from the public prices of each provider: a token does not cost the same with every model.": (
 "Environ %spent% $, estimé d'après les prix publics de chaque fournisseur : un token ne coûte pas le même prix avec chaque modèle.",
 "Unos %spent% $, estimado a partir de los precios públicos de cada proveedor: un token no cuesta lo mismo con cada modelo.",
 "Etwa %spent% $, geschätzt nach den öffentlichen Preisen jedes Anbieters: Ein Token kostet nicht bei jedem Modell gleich viel."),
"(optional)": ("(facultatif)", "(opcional)", "(optional)"),
"Do not use this prompt": ("Ne pas utiliser ce prompt", "No usar este prompt", "Diesen Prompt nicht verwenden"),
"Fill in the fields this prompt needs.": (
 "Remplissez les champs dont ce prompt a besoin.",
 "Rellene los campos que necesita este prompt.",
 "Füllen Sie die Felder aus, die dieser Prompt braucht."),
"%name% for PrestaShop": ("%name% pour PrestaShop", "%name% para PrestaShop", "%name% für PrestaShop"),
"Menu": ("Menu", "Menú", "Menü"),
"Find compatible modules": ("Trouver les modules compatibles", "Buscar módulos compatibles", "Kompatible Module suchen"),
"Compatible modules": ("Modules compatibles", "Módulos compatibles", "Kompatible Module"),
"Other modules can publish tools and prompts here, through the hooks of this module or with the PHP attributes of PrestaShop's MCP server. None is offered before you have searched for it: search again after installing or updating such a module.": (
 "D'autres modules peuvent publier des outils et des prompts ici, par les hooks de ce module ou avec les attributs PHP du serveur MCP de PrestaShop. Aucun n'est proposé avant que vous l'ayez recherché : relancez la recherche après avoir installé ou mis à jour un tel module.",
 "Otros módulos pueden publicar herramientas y prompts aquí, mediante los hooks de este módulo o con los atributos PHP del servidor MCP de PrestaShop. Ninguno se ofrece antes de que lo haya buscado: vuelva a buscar tras instalar o actualizar un módulo así.",
 "Andere Module können hier Werkzeuge und Prompts veröffentlichen, über die Hooks dieses Moduls oder mit den PHP-Attributen des MCP-Servers von PrestaShop. Keines wird angeboten, bevor Sie danach gesucht haben: Suchen Sie erneut, nachdem Sie ein solches Modul installiert oder aktualisiert haben."),
"These modules publish tools or prompts, offered only once Find compatible modules has found them: %modules%.": (
 "Ces modules publient des outils ou des prompts, proposés seulement une fois que Trouver les modules compatibles les a trouvés : %modules%.",
 "Estos módulos publican herramientas o prompts, que solo se ofrecen cuando Buscar módulos compatibles los ha encontrado: %modules%.",
 "Diese Module veröffentlichen Werkzeuge oder Prompts, die erst angeboten werden, wenn Kompatible Module suchen sie gefunden hat: %modules%."),
"Need help?": ("Besoin d'aide ?", "¿Necesita ayuda?", "Brauchen Sie Hilfe?"),
"Most questions are answered in the documentation. For a bug, an idea or a tool you are missing, write to us on GitHub, where the module is built in the open.": (
 "La plupart des questions trouvent leur réponse dans la documentation. Pour un bug, une idée ou un outil qui vous manque, écrivez-nous sur GitHub, où le module est développé en open source.",
 "La mayoría de las preguntas tienen respuesta en la documentación. Para un error, una idea o una herramienta que le falte, escríbanos en GitHub, donde el módulo se desarrolla en abierto.",
 "Die meisten Fragen beantwortet die Dokumentation. Für einen Fehler, eine Idee oder ein fehlendes Werkzeug schreiben Sie uns auf GitHub, wo das Modul offen entwickelt wird."),
"Report a problem or an idea": ("Signaler un problème ou une idée", "Informar de un problema o una idea", "Ein Problem oder eine Idee melden"),
"Documentation": ("Documentation", "Documentación", "Dokumentation"),
"Getting an answer faster": ("Obtenir une réponse plus vite", "Obtener una respuesta más rápida", "Schneller eine Antwort bekommen"),
"Most cases are settled in one exchange when the message is precise enough. Tell us what you can of the following:": (
 "La plupart des cas se règlent en un seul échange quand le message est assez précis. Indiquez-nous ce que vous pouvez parmi :",
 "La mayoría de los casos se resuelven en un solo intercambio cuando el mensaje es bastante preciso. Indíquenos lo que pueda de lo siguiente:",
 "Die meisten Fälle sind mit einem einzigen Austausch erledigt, wenn die Nachricht präzise genug ist. Nennen Sie uns, was Sie können:"),
"The page you were on and what you did.": ("La page sur laquelle vous étiez et ce que vous avez fait.", "La página en la que estaba y lo que hizo.", "Die Seite, auf der Sie waren, und was Sie getan haben."),
"What you expected, and what happened instead.": ("Ce que vous attendiez, et ce qui s'est passé à la place.", "Lo que esperaba y lo que ocurrió en su lugar.", "Was Sie erwartet haben und was stattdessen geschah."),
"The exact wording of the error message, or a screenshot.": ("Le texte exact du message d'erreur, ou une capture d'écran.", "El texto exacto del mensaje de error, o una captura de pantalla.", "Den genauen Wortlaut der Fehlermeldung oder ein Bildschirmfoto."),
"Messages on GitHub are public: never paste a key, a password, the address of your back office or the details of a customer.": (
 "Les messages sur GitHub sont publics : n'y collez jamais une clé, un mot de passe, l'adresse de votre back-office ni les coordonnées d'un client.",
 "Los mensajes en GitHub son públicos: no pegue nunca una clave, una contraseña, la dirección de su back office ni los datos de un cliente.",
 "Nachrichten auf GitHub sind öffentlich: Fügen Sie nie einen Schlüssel, ein Passwort, die Adresse Ihres Back-Office oder die Daten eines Kunden ein."),
"Copy the line below into your message: it answers half the questions we would otherwise have to ask.": (
 "Copiez la ligne ci-dessous dans votre message : elle répond à la moitié des questions que nous aurions à vous poser.",
 "Copie la línea de abajo en su mensaje: responde a la mitad de las preguntas que tendríamos que hacerle.",
 "Kopieren Sie die Zeile unten in Ihre Nachricht: Sie beantwortet die Hälfte der Fragen, die wir sonst stellen müssten."),
"Left out, as they do not run on this version of PrestaShop: %modules%.": (
 "Écartés, car ils ne fonctionnent pas sur cette version de PrestaShop : %modules%.",
 "Descartados, porque no funcionan en esta versión de PrestaShop: %modules%.",
 "Ausgelassen, da sie mit dieser PrestaShop-Version nicht laufen: %modules%."),
"No other module publishes tools or prompts on this shop.": (
 "Aucun autre module ne publie d'outils ou de prompts sur cette boutique.",
 "Ningún otro módulo publica herramientas ni prompts en esta tienda.",
 "Kein anderes Modul veröffentlicht Werkzeuge oder Prompts in diesem Shop."),
"No search yet.": ("Aucune recherche pour l'instant.", "Todavía no se ha buscado.", "Noch nicht gesucht."),
"Compatible modules: %modules%. Last search: %date%.": (
 "Modules compatibles : %modules%. Dernière recherche : %date%.",
 "Módulos compatibles: %modules%. Última búsqueda: %date%.",
 "Kompatible Module: %modules%. Letzte Suche: %date%."),
"No compatible module. Last search: %date%.": (
 "Aucun module compatible. Dernière recherche : %date%.",
 "Ningún módulo compatible. Última búsqueda: %date%.",
 "Kein kompatibles Modul. Letzte Suche: %date%."),
"No compatible module found.": ("Aucun module compatible trouvé.", "No se ha encontrado ningún módulo compatible.", "Kein kompatibles Modul gefunden."),
"Compatible modules found: %modules%.": ("Modules compatibles trouvés : %modules%.", "Módulos compatibles encontrados: %modules%.", "Kompatible Module gefunden: %modules%."),
"Manage tools": ("Gérer les outils", "Gestionar las herramientas", "Werkzeuge verwalten"),
"Manage prompts": ("Gérer les prompts", "Gestionar los prompts", "Prompts verwalten"),
"Tools available: %count%": ("Outils disponibles : %count%", "Herramientas disponibles: %count%", "Verfügbare Werkzeuge: %count%"),
"Prompts available: %count%": ("Prompts disponibles : %count%", "Prompts disponibles: %count%", "Verfügbare Prompts: %count%"),
"Offer the tools of this module": ("Proposer les outils de ce module", "Ofrecer las herramientas de este módulo", "Die Werkzeuge dieses Moduls anbieten"),
"Offer the prompts of this module": ("Proposer les prompts de ce module", "Ofrecer los prompts de este módulo", "Die Prompts dieses Moduls anbieten"),
"Account for PrestaShop's MCP server": (
 "Compte pour le serveur MCP de PrestaShop",
 "Cuenta para el servidor MCP de PrestaShop",
 "Konto für den MCP-Server von PrestaShop"),
"The MCP server module of PrestaShop (ps_mcp_server) offers the tools and prompts of this module too, the tools through compact mode. They act there with the back office rights of this account, and the switches of connected assistants apply.": (
 "Le module serveur MCP de PrestaShop (ps_mcp_server) propose aussi les outils et les prompts de ce module, les outils en mode compact. Ils y agissent avec les droits du back-office de ce compte, et les interrupteurs des assistants connectés s'appliquent.",
 "El módulo servidor MCP de PrestaShop (ps_mcp_server) también ofrece las herramientas y los prompts de este módulo, las herramientas en modo compacto. Actúan allí con los permisos del back office de esta cuenta, y se aplican los interruptores de los asistentes conectados.",
 "Das MCP-Server-Modul von PrestaShop (ps_mcp_server) bietet die Werkzeuge und Prompts dieses Moduls ebenfalls an, die Werkzeuge im kompakten Modus. Sie handeln dort mit den Back-Office-Rechten dieses Kontos, und die Schalter der verbundenen Assistenten gelten."),
"None: the tools and prompts are refused there": (
 "Aucun : les outils et les prompts y sont refusés",
 "Ninguna: las herramientas y los prompts se rechazan allí",
 "Keines: Die Werkzeuge und Prompts werden dort abgelehnt"),
"The account chosen is no longer active: the tools and prompts are refused there until another one is chosen.": (
 "Le compte choisi n'est plus actif : les outils et les prompts y sont refusés tant qu'un autre n'est pas choisi.",
 "La cuenta elegida ya no está activa: las herramientas y los prompts se rechazan allí hasta que se elija otra.",
 "Das gewählte Konto ist nicht mehr aktiv: Die Werkzeuge und Prompts werden dort abgelehnt, bis ein anderes gewählt wird."),
"This account is not an active employee: the account for PrestaShop's MCP server was not changed.": (
 "Ce compte n'est pas un employé actif : le compte pour le serveur MCP de PrestaShop n'a pas été changé.",
 "Esta cuenta no es un empleado activo: la cuenta para el servidor MCP de PrestaShop no se ha cambiado.",
 "Dieses Konto ist kein aktiver Mitarbeiter: Das Konto für den MCP-Server von PrestaShop wurde nicht geändert."),
"This prompt is not available.": (
 "Ce prompt n'est pas disponible.",
 "Este prompt no está disponible.",
 "Dieser Prompt ist nicht verfügbar."),
"Approve": (
 "Approuver",
 "Aprobar",
 "Genehmigen"),
"Approved": (
 "Approuvé",
 "Aprobado",
 "Genehmigt"),
"Refused": (
 "Refusé",
 "Rechazado",
 "Abgelehnt"),
"Working...": (
 "En cours…",
 "Trabajando…",
 "In Arbeit…"),
"Earlier messages were summarized to keep the cost down.": (
 "Les messages plus anciens ont été résumés pour réduire le coût.",
 "Los mensajes más antiguos se han resumido para reducir el coste.",
 "Ältere Nachrichten wurden zusammengefasst, um die Kosten zu senken."),
"The assistant is still answering. Wait for its reply.": (
 "L'assistant est encore en train de répondre. Attendez sa réponse.",
 "El asistente aún está respondiendo. Espere su respuesta.",
 "Der Assistent antwortet noch. Warten Sie seine Antwort ab."),
"Something went wrong. Try again.": (
 "Un problème est survenu. Réessayez.",
 "Algo ha fallado. Inténtelo de nuevo.",
 "Etwas ist schiefgelaufen. Versuchen Sie es erneut."),
"Powered by": (
 "Propulsé par",
 "Con la tecnología de",
 "Bereitgestellt von"),
"The assistant has been removed.": (
 "L'assistant a été retiré.",
 "El asistente se ha eliminado.",
 "Der Assistent wurde entfernt."),
"No assistant is switched on. Add one in the module settings.": (
 "Aucun assistant n'est activé. Ajoutez-en un dans les réglages du module.",
 "No hay ningún asistente activado. Añada uno en los ajustes del módulo.",
 "Kein Assistent ist aktiviert. Fügen Sie in den Moduleinstellungen einen hinzu."),
"Answer the change waiting for your approval first.": (
 "Répondez d'abord à la modification qui attend votre accord.",
 "Responda primero al cambio que espera su aprobación.",
 "Beantworten Sie zuerst die Änderung, die auf Ihre Genehmigung wartet."),
"The assistant could not answer. Check its key in the module settings, then try again.": (
 "L'assistant n'a pas pu répondre. Vérifiez sa clé dans les réglages du module, puis réessayez.",
 "El asistente no ha podido responder. Compruebe su clave en los ajustes del módulo e inténtelo de nuevo.",
 "Der Assistent konnte nicht antworten. Prüfen Sie seinen Schlüssel in den Moduleinstellungen und versuchen Sie es erneut."),
"Ask another assistant": (
 "Demander à un autre assistant",
 "Preguntar a otro asistente",
 "Einen anderen Assistenten fragen"),
"The files of the assistant are missing from this copy of the module. Install the module from its release zip.": (
 "Les fichiers de l'assistant manquent dans cette copie du module. Installez le module depuis le zip de sa version.",
 "Faltan los archivos del asistente en esta copia del módulo. Instale el módulo desde el zip de su versión.",
 "In dieser Kopie des Moduls fehlen die Dateien des Assistenten. Installieren Sie das Modul aus dem Zip seiner Version."),
"AI providers": (
 "Fournisseurs IA",
 "Proveedores de IA",
 "KI-Anbieter"),
"AI provider": (
 "Fournisseur IA",
 "Proveedor de IA",
 "KI-Anbieter"),
"Your AI providers": (
 "Vos fournisseurs IA",
 "Sus proveedores de IA",
 "Ihre KI-Anbieter"),
"Add an AI provider": (
 "Ajouter un fournisseur IA",
 "Añadir un proveedor de IA",
 "KI-Anbieter hinzufügen"),
"Add an AI provider first: the key of an AI company, or the AI of your computer.": (
 "Ajoutez d'abord un fournisseur IA : la clé d'une société d'IA, ou l'IA de votre ordinateur.",
 "Añada primero un proveedor de IA: la clave de una empresa de IA o la IA de su ordenador.",
 "Fügen Sie zuerst einen KI-Anbieter hinzu: den Schlüssel eines KI-Unternehmens oder die KI Ihres Computers."),
"The AI companies whose key you use, or the AI of your own computer.": (
 "Les sociétés d'IA dont vous utilisez la clé, ou l'IA de votre propre ordinateur.",
 "Las empresas de IA cuya clave utiliza, o la IA de su propio ordenador.",
 "Die KI-Unternehmen, deren Schlüssel Sie verwenden, oder die KI Ihres eigenen Computers."),
"Each one is added once. The built-in assistant, the chatbot of your shop and the memory then choose among them, each on its own page, without depending on one another.": (
 "Chacun est ajouté une seule fois. L'assistant intégré, le chatbot de votre boutique et la mémoire choisissent ensuite parmi eux, chacun sur sa page, sans dépendre les uns des autres.",
 "Cada uno se añade una sola vez. El asistente integrado, el chatbot de su tienda y la memoria eligen después entre ellos, cada uno en su página, sin depender unos de otros.",
 "Jeder wird nur einmal hinzugefügt. Der integrierte Assistent, der Chatbot Ihres Shops und das Gedächtnis wählen dann daraus, jeder auf seiner eigenen Seite und unabhängig voneinander."),
"No provider yet. Add the key of an AI company, or use the AI of your computer.": (
 "Aucun fournisseur pour l'instant. Ajoutez la clé d'une société d'IA, ou utilisez l'IA de votre ordinateur.",
 "Todavía no hay ningún proveedor. Añada la clave de una empresa de IA o utilice la IA de su ordenador.",
 "Noch kein Anbieter. Fügen Sie den Schlüssel eines KI-Unternehmens hinzu oder verwenden Sie die KI Ihres Computers."),
"Key": (
 "Clé",
 "Clave",
 "Schlüssel"),
"Used by": (
 "Utilisé par",
 "Utilizado por",
 "Verwendet von"),
"Nothing yet": (
 "Rien pour l'instant",
 "Nada por ahora",
 "Noch nichts"),
"Works": (
 "Fonctionne",
 "Funciona",
 "Funktioniert"),
"Not tested yet": (
 "Pas encore testée",
 "Aún sin probar",
 "Noch nicht getestet"),
"key refused": (
 "clé refusée",
 "clave rechazada",
 "Schlüssel abgelehnt"),
"Its provider refused the key": (
 "Son fournisseur a refusé la clé",
 "Su proveedor rechazó la clave",
 "Sein Anbieter hat den Schlüssel abgelehnt"),
"Your computer": (
 "Votre ordinateur",
 "Su ordenador",
 "Ihr Computer"),
"Use the AI of your computer": (
 "Utiliser l'IA de votre ordinateur",
 "Utilizar la IA de su ordenador",
 "Die KI Ihres Computers verwenden"),
"Use an AI running on your own computer: Ollama, LM Studio or any software that speaks the OpenAI API. Your conversations and your shop data go to your computer, not to an AI company, and there is no key to pay for.": (
 "Utilisez une IA qui tourne sur votre propre ordinateur : Ollama, LM Studio ou tout logiciel qui parle l'API d'OpenAI. Vos conversations et les données de votre boutique vont sur votre ordinateur, pas chez une société d'IA, et il n'y a aucune clé à payer.",
 "Utilice una IA que se ejecuta en su propio ordenador: Ollama, LM Studio o cualquier programa que hable la API de OpenAI. Sus conversaciones y los datos de su tienda van a su ordenador, no a una empresa de IA, y no hay ninguna clave que pagar.",
 "Verwenden Sie eine KI, die auf Ihrem eigenen Computer läuft: Ollama, LM Studio oder jede Software, die die API von OpenAI spricht. Ihre Unterhaltungen und die Daten Ihres Shops gehen an Ihren Computer, nicht an ein KI-Unternehmen, und es ist kein Schlüssel zu bezahlen."),
"Save it among your providers": (
 "L'enregistrer parmi vos fournisseurs",
 "Guardarla entre sus proveedores",
 "Unter Ihren Anbietern speichern"),
"Create a key at %provider%": (
 "Créer une clé chez %provider%",
 "Crear una clave en %provider%",
 "Schlüssel bei %provider% erstellen"),
"Stored encrypted on your shop and only sent to this provider. It is not the subscription to its chat: a key is created, and paid for, in its console.": (
 "Conservée chiffrée sur votre boutique et envoyée à ce seul fournisseur. Ce n'est pas l'abonnement à son chat : une clé se crée, et se paie, dans sa console.",
 "Se guarda cifrada en su tienda y solo se envía a este proveedor. No es la suscripción a su chat: una clave se crea, y se paga, en su consola.",
 "Verschlüsselt in Ihrem Shop gespeichert und nur an diesen Anbieter gesendet. Es ist nicht das Abonnement seines Chats: Ein Schlüssel wird in seiner Konsole erstellt und bezahlt."),
"How it is called in the lists of these pages. Useful with two keys of the same company. Optional.": (
 "Son nom dans les listes de ces pages. Utile avec deux clés de la même société. Facultatif.",
 "Su nombre en las listas de estas páginas. Útil con dos claves de la misma empresa. Opcional.",
 "Sein Name in den Listen dieser Seiten. Nützlich bei zwei Schlüsseln desselben Unternehmens. Optional."),
"Remove this provider and its key?": (
 "Retirer ce fournisseur et sa clé ?",
 "¿Quitar este proveedor y su clave?",
 "Diesen Anbieter und seinen Schlüssel entfernen?"),
"Set for all shops": (
 "Défini pour toutes les boutiques",
 "Definido para todas las tiendas",
 "Für alle Shops festgelegt"),
"Set for the group of shops": (
 "Défini pour le groupe de boutiques",
 "Definido para el grupo de tiendas",
 "Für die Shopgruppe festgelegt"),
"The provider has been removed.": (
 "Le fournisseur a été retiré.",
 "Se ha quitado el proveedor.",
 "Der Anbieter wurde entfernt."),
"This provider is in use: %uses%. Choose another one there first, then remove it.": (
 "Ce fournisseur est utilisé : %uses%. Choisissez-en d'abord un autre à cet endroit, puis retirez-le.",
 "Este proveedor está en uso: %uses%. Elija primero otro allí y después quítelo.",
 "Dieser Anbieter wird verwendet: %uses%. Wählen Sie dort zuerst einen anderen und entfernen Sie ihn dann."),
"The provider was not saved: choose it and type its key.": (
 "Le fournisseur n'a pas été enregistré : choisissez-le et saisissez sa clé.",
 "El proveedor no se ha guardado: elíjalo y escriba su clave.",
 "Der Anbieter wurde nicht gespeichert: Wählen Sie ihn und geben Sie seinen Schlüssel ein."),
"%provider% answers. Models you can use: %count%.": (
 "%provider% répond. Modèles utilisables : %count%.",
 "%provider% responde. Modelos que puede utilizar: %count%.",
 "%provider% antwortet. Nutzbare Modelle: %count%."),
"%provider% refused the key. Check it and type it again.": (
 "%provider% a refusé la clé. Vérifiez-la et saisissez-la à nouveau.",
 "%provider% ha rechazado la clave. Compruébela y escríbala de nuevo.",
 "%provider% hat den Schlüssel abgelehnt. Prüfen Sie ihn und geben Sie ihn erneut ein."),
"%provider% did not answer. The key is saved: test it again in a moment.": (
 "%provider% n'a pas répondu. La clé est enregistrée : testez-la à nouveau dans un moment.",
 "%provider% no ha respondido. La clave está guardada: pruébela de nuevo dentro de un momento.",
 "%provider% hat nicht geantwortet. Der Schlüssel ist gespeichert: Testen Sie ihn gleich noch einmal."),
"%provider% is offline. Start O'So AI Relay on the computer where your AI runs, then test again.": (
 "%provider% est hors ligne. Lancez O'So AI Relay sur l'ordinateur où tourne votre IA, puis testez à nouveau.",
 "%provider% está sin conexión. Inicie O'So AI Relay en el ordenador donde se ejecuta su IA y pruebe de nuevo.",
 "%provider% ist offline. Starten Sie O'So AI Relay auf dem Computer, auf dem Ihre KI läuft, und testen Sie erneut."),
"The relay offers no model able to call tools, or it was unlinked. Start it and test your AI again.": (
 "Le relais ne propose aucun modèle capable d'appeler des outils, ou il a été délié. Lancez-le et testez à nouveau votre IA.",
 "El relé no ofrece ningún modelo capaz de llamar a herramientas, o se ha desvinculado. Inícielo y pruebe de nuevo su IA.",
 "Das Relay bietet kein Modell, das Werkzeuge aufrufen kann, oder es wurde getrennt. Starten Sie es und testen Sie Ihre KI erneut."),
"Provider and model": (
 "Fournisseur et modèle",
 "Proveedor y modelo",
 "Anbieter und Modell"),
"Automatic": (
 "Automatique",
 "Automático",
 "Automatisch"),
"Automatic (%model%)": (
 "Automatique (%model%)",
 "Automático (%model%)",
 "Automatisch (%model%)"),
"The company, or the AI of your computer, that answers, and its model for each new conversation: it can be changed in the chat for one conversation.": (
 "La société, ou l'IA de votre ordinateur, qui répond, et son modèle pour chaque nouvelle conversation : il peut être changé dans le chat pour une conversation.",
 "La empresa, o la IA de su ordenador, que responde, y su modelo para cada conversación nueva: se puede cambiar en el chat para una conversación.",
 "Das Unternehmen oder die KI Ihres Computers, das antwortet, und sein Modell für jede neue Unterhaltung: Es lässt sich im Chat für eine Unterhaltung ändern."),
"answers in the chat and acts on the shop, with the model chosen above": (
 "répond dans le chat et agit sur la boutique, avec le modèle choisi ci-dessus",
 "responde en el chat y actúa en la tienda, con el modelo elegido arriba",
 "antwortet im Chat und handelt im Shop, mit dem oben gewählten Modell"),
"On No, this assistant answers no employee. The chatbot of your shop is not concerned.": (
 "Sur Non, cet assistant ne répond à aucun employé. Le chatbot de votre boutique n'est pas concerné.",
 "En No, este asistente no responde a ningún empleado. El chatbot de su tienda no se ve afectado.",
 "Bei Nein antwortet dieser Assistent keinem Mitarbeiter. Der Chatbot Ihres Shops ist davon nicht betroffen."),
"No assistant yet. Add one to get the chat in your back office.": (
 "Aucun assistant pour l'instant. Ajoutez-en un pour avoir le chat dans votre back-office.",
 "Todavía no hay ningún asistente. Añada uno para tener el chat en su back office.",
 "Noch kein Assistent. Fügen Sie einen hinzu, um den Chat in Ihrem Backoffice zu erhalten."),
"Choose one of your AI providers for this assistant.": (
 "Choisissez un de vos fournisseurs IA pour cet assistant.",
 "Elija uno de sus proveedores de IA para este asistente.",
 "Wählen Sie einen Ihrer KI-Anbieter für diesen Assistenten."),
"Assistant saved. Model in use: %model%.": (
 "Assistant enregistré. Modèle utilisé : %model%.",
 "Asistente guardado. Modelo en uso: %model%.",
 "Assistent gespeichert. Verwendetes Modell: %model%."),
"Assistant saved, but it cannot answer: the key of %provider% was refused. Type another one on the page AI providers.": (
 "Assistant enregistré, mais il ne peut pas répondre : la clé de %provider% a été refusée. Saisissez-en une autre sur la page Fournisseurs IA.",
 "Asistente guardado, pero no puede responder: se rechazó la clave de %provider%. Escriba otra en la página Proveedores de IA.",
 "Assistent gespeichert, aber er kann nicht antworten: Der Schlüssel von %provider% wurde abgelehnt. Geben Sie auf der Seite KI-Anbieter einen anderen ein."),
"Assistant saved, but %provider% listed no model for it yet. Test this provider on the page AI providers.": (
 "Assistant enregistré, mais %provider% n'a encore donné aucun modèle pour lui. Testez ce fournisseur sur la page Fournisseurs IA.",
 "Asistente guardado, pero %provider% aún no ha dado ningún modelo para él. Pruebe este proveedor en la página Proveedores de IA.",
 "Assistent gespeichert, aber %provider% hat noch kein Modell dafür angegeben. Testen Sie diesen Anbieter auf der Seite KI-Anbieter."),
"Lets the assistant remember past conversations and recall them later, each one kept to the employee who had it. It embeds them with a provider - one of the page AI providers, or Voyage - and is billed for that. Off by default.": (
 "Permet à l'assistant de se souvenir des conversations passées et de les retrouver plus tard, chacune réservée à l'employé qui l'a eue. Il les encode avec un fournisseur - un de la page Fournisseurs IA, ou Voyage - et cela est facturé. Désactivée par défaut.",
 "Permite al asistente recordar conversaciones pasadas y recuperarlas más tarde, cada una reservada al empleado que la tuvo. Las codifica con un proveedor - uno de la página Proveedores de IA, o Voyage - y eso se factura. Desactivada por defecto.",
 "Lässt den Assistenten sich an vergangene Unterhaltungen erinnern und sie später abrufen, jede nur für den Mitarbeiter, der sie geführt hat. Er bettet sie mit einem Anbieter ein - einem der Seite KI-Anbieter oder Voyage - und das wird berechnet. Standardmäßig aus."),
"The providers of the page AI providers use the key they already have. Voyage is embeddings only, so it asks for its own key below.": (
 "Ceux de la page Fournisseurs IA utilisent la clé qu'ils ont déjà. Voyage ne fait que des embeddings et demande donc sa propre clé ci-dessous.",
 "Los de la página Proveedores de IA utilizan la clave que ya tienen. Voyage solo hace embeddings, así que pide su propia clave abajo.",
 "Die der Seite KI-Anbieter verwenden den Schlüssel, den sie schon haben. Voyage bietet nur Embeddings und verlangt deshalb unten einen eigenen Schlüssel."),
"Add OpenAI, Gemini, Mistral or Cohere on the page AI providers first, or pick Voyage, to give the memory a key.": (
 "Ajoutez d'abord OpenAI, Gemini, Mistral ou Cohere sur la page Fournisseurs IA, ou choisissez Voyage, pour donner une clé à la mémoire.",
 "Añada primero OpenAI, Gemini, Mistral o Cohere en la página Proveedores de IA, o elija Voyage, para dar una clave a la memoria.",
 "Fügen Sie zuerst OpenAI, Gemini, Mistral oder Cohere auf der Seite KI-Anbieter hinzu oder wählen Sie Voyage, um dem Gedächtnis einen Schlüssel zu geben."),
"A chat bubble on the shop that answers your customers. It has its own provider, model and limits: the built-in assistant of your employees changes nothing to it.": (
 "Une bulle de chat sur la boutique qui répond à vos clients. Elle a son fournisseur, son modèle et ses limites : l'assistant intégré de vos employés n'y change rien.",
 "Una burbuja de chat en la tienda que responde a sus clientes. Tiene su proveedor, su modelo y sus límites: el asistente integrado de sus empleados no cambia nada en ella.",
 "Eine Chatblase im Shop, die Ihren Kunden antwortet. Sie hat ihren eigenen Anbieter, ihr Modell und ihre Grenzen: Der integrierte Assistent Ihrer Mitarbeiter ändert daran nichts."),
"Who answers your customers, among your AI providers. Automatic takes a model of the middle of the range.": (
 "Qui répond à vos clients, parmi vos fournisseurs IA. Automatique prend un modèle de milieu de gamme.",
 "Quién responde a sus clientes, entre sus proveedores de IA. Automático toma un modelo de gama media.",
 "Wer Ihren Kunden antwortet, unter Ihren KI-Anbietern. Automatisch nimmt ein Modell der mittleren Klasse."),
"Your customers do not see the chat: its provider refused the key. Type another one, or choose another provider below.": (
 "Vos clients ne voient pas le chat : son fournisseur a refusé la clé. Saisissez-en une autre, ou choisissez un autre fournisseur ci-dessous.",
 "Sus clientes no ven el chat: su proveedor ha rechazado la clave. Escriba otra o elija otro proveedor abajo.",
 "Ihre Kunden sehen den Chat nicht: Sein Anbieter hat den Schlüssel abgelehnt. Geben Sie einen anderen ein oder wählen Sie unten einen anderen Anbieter."),
"Your customers do not see the chat: choose the provider that answers them below.": (
 "Vos clients ne voient pas le chat : choisissez ci-dessous le fournisseur qui leur répond.",
 "Sus clientes no ven el chat: elija abajo el proveedor que les responde.",
 "Ihre Kunden sehen den Chat nicht: Wählen Sie unten den Anbieter, der ihnen antwortet."),
"The provider of the chatbot": (
 "Le fournisseur du chatbot",
 "El proveedor del chatbot",
 "Der Anbieter des Chatbots"),
"Provider that writes it again": (
 "Fournisseur qui la réécrit",
 "Proveedor que la reescribe",
 "Anbieter, der sie neu schreibt"),
"The provider and the model that write the answer again. A small model is enough and costs less. Its tokens count in the limits of the chatbot.": (
 "Le fournisseur et le modèle qui réécrivent la réponse. Un petit modèle suffit et coûte moins cher. Ses tokens comptent dans les limites du chatbot.",
 "El proveedor y el modelo que reescriben la respuesta. Un modelo pequeño basta y cuesta menos. Sus tokens cuentan en los límites del chatbot.",
 "Der Anbieter und das Modell, die die Antwort neu schreiben. Ein kleines Modell genügt und kostet weniger. Seine Token zählen zu den Grenzen des Chatbots."),
"Once a limit is reached, the chatbot stops answering and the bubble sends your customers to the contact page. The caps of the page Built-in assistant do not count here.": (
 "Une limite atteinte, le chatbot ne répond plus et la bulle envoie vos clients vers la page de contact. Les plafonds de la page Assistant intégré ne comptent pas ici.",
 "Al alcanzar un límite, el chatbot deja de responder y la burbuja envía a sus clientes a la página de contacto. Los topes de la página Asistente integrado no cuentan aquí.",
 "Ist eine Grenze erreicht, antwortet der Chatbot nicht mehr und die Blase schickt Ihre Kunden zur Kontaktseite. Die Obergrenzen der Seite Integrierter Assistent zählen hier nicht."),
"Tokens per month for the shop": (
 "Tokens par mois pour la boutique",
 "Tokens por mes para la tienda",
 "Token pro Monat für den Shop"),
"The most the chatbot may spend in a calendar month, every conversation together. 0 for no limit.": (
 "Le maximum que le chatbot peut dépenser dans un mois civil, toutes conversations confondues. 0 pour aucune limite.",
 "Lo máximo que el chatbot puede gastar en un mes natural, todas las conversaciones juntas. 0 para ningún límite.",
 "Das Höchste, was der Chatbot in einem Kalendermonat ausgeben darf, alle Unterhaltungen zusammen. 0 für keine Grenze."),
"This month: %tokens% tokens, about $%cost% at the public prices of the provider.": (
 "Ce mois-ci : %tokens% tokens, environ %cost% $ aux prix publics du fournisseur.",
 "Este mes: %tokens% tokens, unos %cost% $ a los precios públicos del proveedor.",
 "Diesen Monat: %tokens% Token, etwa %cost% $ zu den öffentlichen Preisen des Anbieters."),
"This provider does not exist: the chatbot keeps the one it had.": (
 "Ce fournisseur n'existe pas : le chatbot garde celui qu'il avait.",
 "Este proveedor no existe: el chatbot conserva el que tenía.",
 "Diesen Anbieter gibt es nicht: Der Chatbot behält den bisherigen."),
"This provider does not list this model: the chatbot answers with one picked for it.": (
 "Ce fournisseur ne propose pas ce modèle : le chatbot répond avec un modèle choisi pour lui.",
 "Este proveedor no ofrece este modelo: el chatbot responde con uno elegido para él.",
 "Dieser Anbieter führt dieses Modell nicht: Der Chatbot antwortet mit einem für ihn gewählten."),
"Key refused": (
 "Clé refusée",
 "Clave rechazada",
 "Schlüssel abgelehnt"),
"Edit the assistant": (
 "Modifier l'assistant",
 "Editar el asistente",
 "Assistenten bearbeiten"),
"Add an assistant": (
 "Ajouter un assistant",
 "Añadir un asistente",
 "Assistenten hinzufügen"),
"Assistant": (
 "Assistant",
 "Asistente",
 "Assistent"),
"API key": (
 "Clé API",
 "Clave API",
 "API-Schlüssel"),
"Leave empty to keep the key already saved.": (
 "Laissez vide pour garder la clé déjà enregistrée.",
 "Déjelo vacío para conservar la clave ya guardada.",
 "Leer lassen, um den bereits gespeicherten Schlüssel zu behalten."),
"Role": (
 "Rôle",
 "Función",
 "Rolle"),
"For example: SEO and product pages. Optional: with one assistant switched on, it does everything. With several, the default one hands each the work of its role.": (
 "Par exemple : SEO et fiches produits. Facultatif : avec un seul assistant activé, il fait tout. Avec plusieurs, celui par défaut confie à chacun le travail de son rôle.",
 "Por ejemplo: SEO y fichas de producto. Opcional: con un solo asistente activado, lo hace todo. Con varios, el predeterminado encarga a cada uno el trabajo de su función.",
 "Zum Beispiel: SEO und Produktseiten. Optional: Ist nur ein Assistent aktiviert, erledigt er alles. Bei mehreren gibt der Standardassistent jedem die Arbeit seiner Rolle."),
"Active": (
 "Actif",
 "Activo",
 "Aktiv"),
"Advanced. Leave empty to follow the level. Required for Ollama if your server has several models. For an assistant that makes images, an image model such as gemini-2.5-flash-image or gpt-image-1.": (
 "Avancé. Laissez vide pour suivre le niveau. Obligatoire pour Ollama si votre serveur a plusieurs modèles. Pour un assistant qui crée des images, un modèle d'images comme gemini-2.5-flash-image ou gpt-image-1.",
 "Avanzado. Déjelo vacío para seguir el nivel. Obligatorio para Ollama si su servidor tiene varios modelos. Para un asistente que crea imágenes, un modelo de imágenes como gemini-2.5-flash-image o gpt-image-1.",
 "Erweitert. Leer lassen, um der Stufe zu folgen. Für Ollama erforderlich, wenn Ihr Server mehrere Modelle hat. Für einen Assistenten, der Bilder erstellt, ein Bildmodell wie gemini-2.5-flash-image oder gpt-image-1."),
"Cancel": (
 "Annuler",
 "Cancelar",
 "Abbrechen"),
"Your assistants": (
 "Vos assistants",
 "Sus asistentes",
 "Ihre Assistenten"),
"The chat opens with the button at the top right of every back office page. It acts with the rights of the employee signed in and asks for approval before any change. One assistant switched on does everything; with several, each takes its role.": (
 "Le chat s'ouvre avec le bouton en haut à droite de chaque page du back-office. Il agit avec les droits de l'employé connecté et demande votre accord avant toute modification. Un seul assistant activé fait tout ; avec plusieurs, chacun prend son rôle.",
 "El chat se abre con el botón de arriba a la derecha de cada página del back office. Actúa con los derechos del empleado conectado y pide aprobación antes de cualquier cambio. Un solo asistente activado lo hace todo; con varios, cada uno asume su función.",
 "Der Chat öffnet sich über die Schaltfläche oben rechts auf jeder Back-Office-Seite. Er handelt mit den Rechten des angemeldeten Mitarbeiters und fragt vor jeder Änderung nach Genehmigung. Ein aktivierter Assistent erledigt alles; bei mehreren übernimmt jeder seine Rolle."),
"Model": (
 "Modèle",
 "Modelo",
 "Modell"),
"This month": (
 "Ce mois-ci",
 "Este mes",
 "Diesen Monat"),
"Default": (
 "Par défaut",
 "Predeterminado",
 "Standard"),
"Everything": (
 "Tout",
 "Todo",
 "Alles"),
"not checked yet": (
 "pas encore vérifié",
 "aún sin comprobar",
 "noch nicht geprüft"),
"Edit": (
 "Modifier",
 "Editar",
 "Bearbeiten"),
"Test the key": (
 "Tester la clé",
 "Probar la clave",
 "Schlüssel testen"),
"Make default": (
 "Mettre par défaut",
 "Establecer como predeterminado",
 "Als Standard festlegen"),
"Remove this assistant?": (
 "Retirer cet assistant ?",
 "¿Eliminar este asistente?",
 "Diesen Assistenten entfernen?"),
"Monthly cap, all assistants": (
 "Plafond mensuel, tous assistants",
 "Límite mensual, todos los asistentes",
 "Monatliche Grenze, alle Assistenten"),
"Instructions for the shop": (
 "Consignes de la boutique",
 "Instrucciones de la tienda",
 "Anweisungen des Shops"),
"Added to every conversation, for every assistant. For example: how to address customers, delivery times, house style.": (
 "Ajoutées à chaque conversation, pour tous les assistants. Par exemple : comment s'adresser aux clients, délais de livraison, style maison.",
 "Se añaden a cada conversación, para todos los asistentes. Por ejemplo: cómo dirigirse a los clientes, plazos de entrega, estilo de la casa.",
 "Werden jedem Gespräch für alle Assistenten hinzugefügt. Zum Beispiel: Anrede der Kunden, Lieferzeiten, Hausstil."),
"Attach files from your computer": (
 "Joindre des fichiers depuis votre ordinateur",
 "Adjuntar archivos desde su ordenador",
 "Dateien von Ihrem Computer anhängen"),
"Remove this file": (
 "Retirer ce fichier",
 "Quitar este archivo",
 "Diese Datei entfernen"),
"Up to 5 files per message.": (
 "5 fichiers au maximum par message.",
 "Hasta 5 archivos por mensaje.",
 "Höchstens 5 Dateien pro Nachricht."),
"This file cannot be sent: only images, PDF and text files up to 5 MB are accepted.": (
 "Ce fichier ne peut pas être envoyé : seuls les images, les PDF et les fichiers texte jusqu'à 5 Mo sont acceptés.",
 "Este archivo no se puede enviar: solo se aceptan imágenes, PDF y archivos de texto de hasta 5 MB.",
 "Diese Datei kann nicht gesendet werden: Es werden nur Bilder, PDF- und Textdateien bis 5 MB angenommen."),
"Images": (
 "Images",
 "Imágenes",
 "Bilder"),
"creates pictures; it never leads the chat, the default assistant asks it for them": (
 "crée des visuels ; il ne mène jamais le chat, l'assistant par défaut les lui demande",
 "crea imágenes; nunca dirige el chat, el asistente predeterminado se las pide",
 "erstellt Bilder; er führt nie den Chat, der Standardassistent bittet ihn darum"),
"Enlarge": (
 "Agrandir",
 "Ampliar",
 "Vergrößern"),
"Reduce": (
 "Réduire",
 "Reducir",
 "Verkleinern"),
"This is an AI and can make mistakes.": (
 "Ceci est une IA et peut commettre des erreurs.",
 "Esto es una IA y puede cometer errores.",
 "Dies ist eine KI und kann Fehler machen."),
"Employees allowed to use the built-in assistant": (
 "Employés autorisés à utiliser l'assistant intégré",
 "Empleados autorizados a usar el asistente integrado",
 "Mitarbeiter, die den integrierten Assistenten nutzen dürfen"),
"The chat acts with the rights of the employee using it, never more. Administrators always have it.": (
 "Le chat agit avec les droits de l'employé qui l'utilise, jamais plus. Les administrateurs y ont toujours accès.",
 "El chat actúa con los derechos del empleado que lo usa, nunca más. Los administradores siempre tienen acceso.",
 "Der Chat handelt mit den Rechten des Mitarbeiters, der ihn nutzt, nie mit mehr. Administratoren haben immer Zugriff."),
"Open source under the AFL-3.0 licence": (
 "Open source sous licence AFL-3.0",
 "Código abierto bajo licencia AFL-3.0",
 "Open Source unter der Lizenz AFL-3.0"),
"Deep thinking": (
 "Réflexion approfondie",
 "Razonamiento profundo",
 "Gründliches Nachdenken"),
"Slower, uses more tokens": (
 "Plus lent, plus de tokens",
 "Más lento, usa más tokens",
 "Langsamer, mehr Tokens"),
"Thinking": (
 "Réflexion",
 "Razonamiento",
 "Nachdenken"),
"Web search": (
 "Recherche en ligne",
 "Búsqueda en la web",
 "Websuche"),
"Web pages cited as sources": (
 "Pages web citées en source",
 "Páginas web citadas como fuente",
 "Webseiten als Quellen zitiert"),
"Remember this conversation": (
 "Retenir cette conversation",
 "Recordar esta conversación",
 "Diese Unterhaltung merken"),
"No memory": (
 "Sans mémoire",
 "Sin memoria",
 "Ohne Gedächtnis"),
"Remove %name%": (
 "Retirer %name%",
 "Quitar %name%",
 "%name% entfernen"),
"Thought it through": (
 "A réfléchi",
 "Lo ha pensado",
 "Hat nachgedacht"),
"Claude and Gemini search the web on their own. Pick one of them to search for the other assistants too, with its key: its searches count in its tokens.": (
 "Claude et Gemini font leurs recherches en ligne eux-mêmes. Choisissez l'un d'eux pour qu'il cherche aussi pour les autres assistants, avec sa clé : ses recherches comptent dans ses tokens.",
 "Claude y Gemini buscan en la web por sí mismos. Elija uno de ellos para que busque también para los demás asistentes, con su clave: sus búsquedas cuentan en sus tokens.",
 "Claude und Gemini suchen selbst im Web. Wählen Sie einen von beiden, damit er auch für die anderen Assistenten sucht, mit seinem Schlüssel: Seine Suchen zählen zu seinen Tokens."),
"Available once a Claude or Gemini assistant and an assistant of another provider are both set up.": (
 "Disponible dès qu'un assistant Claude ou Gemini et un assistant d'un autre fournisseur sont tous deux configurés.",
 "Disponible en cuanto haya configurados un asistente Claude o Gemini y un asistente de otro proveedor.",
 "Verfügbar, sobald sowohl ein Claude- oder Gemini-Assistent als auch ein Assistent eines anderen Anbieters eingerichtet sind."),
"Read the module settings": (
 "Lire les réglages du module",
 "Leer los ajustes del módulo",
 "Moduleinstellungen lesen"),
"List the scheduled tasks": (
 "Lister les tâches planifiées",
 "Listar las tareas programadas",
 "Geplante Aufgaben auflisten"),
"Create a scheduled task": (
 "Créer une tâche planifiée",
 "Crear una tarea programada",
 "Geplante Aufgabe erstellen"),
"Change a scheduled task": (
 "Modifier une tâche planifiée",
 "Cambiar una tarea programada",
 "Geplante Aufgabe ändern"),
"Pause or resume a scheduled task": (
 "Mettre en pause ou reprendre une tâche planifiée",
 "Pausar o reanudar una tarea programada",
 "Geplante Aufgabe pausieren oder fortsetzen"),
"Delete a scheduled task": (
 "Supprimer une tâche planifiée",
 "Eliminar una tarea programada",
 "Geplante Aufgabe löschen"),
"Scheduled tasks": (
 "Tâches planifiées",
 "Tareas programadas",
 "Geplante Aufgaben"),
"No scheduled task yet. Ask the assistant to set one up.": (
 "Aucune tâche planifiée pour l'instant. Demandez à l'assistant d'en créer une.",
 "Todavía no hay ninguna tarea programada. Pide al asistente que cree una.",
 "Noch keine geplante Aufgabe. Bitten Sie den Assistenten, eine einzurichten."),
"Manual": (
 "Manuel",
 "Manual",
 "Manuell"),
"Auto": (
 "Auto",
 "Auto",
 "Auto"),
"Paused": (
 "En pause",
 "En pausa",
 "Pausiert"),
"Every hour at minute %minute%": (
 "Toutes les heures à la minute %minute%",
 "Cada hora en el minuto %minute%",
 "Stündlich zur Minute %minute%"),
"Every day at %time%": (
 "Tous les jours à %time%",
 "Todos los días a las %time%",
 "Täglich um %time%"),
"Every week on %days% at %time%": (
 "Chaque semaine le %days% à %time%",
 "Cada semana el %days% a las %time%",
 "Wöchentlich am %days% um %time%"),
"Every month on day %day% at %time%": (
 "Chaque mois le %day% à %time%",
 "Cada mes el día %day% a las %time%",
 "Monatlich am %day%. um %time%"),
"Runs with the rights of %name%": (
 "S'exécute avec les droits de %name%",
 "Se ejecuta con los permisos de %name%",
 "Läuft mit den Rechten von %name%"),
"See the content": (
 "Voir le contenu",
 "Ver el contenido",
 "Inhalt anzeigen"),
"Create": (
 "Créer",
 "Crear",
 "Erstellen"),
"Update": (
 "Mettre à jour",
 "Actualizar",
 "Aktualisieren"),
"Name": (
 "Nom",
 "Nombre",
 "Name"),
"Instruction": (
 "Instruction",
 "Instrucción",
 "Anweisung"),
"Frequency": (
 "Fréquence",
 "Frecuencia",
 "Häufigkeit"),
"Runs with the rights of": (
 "S'exécute avec les droits de",
 "Se ejecuta con los permisos de",
 "Läuft mit den Rechten von"),
"How it runs": (
 "Mode d'exécution",
 "Modo de ejecución",
 "Ausführungsmodus"),
"Manual: each change the task asks for waits for your approval. Auto: the task makes its changes without asking.": (
 "Manuel : chaque modification demandée par la tâche attend votre accord. Auto : la tâche fait ses modifications sans demander.",
 "Manual: cada cambio que pide la tarea espera su aprobación. Auto: la tarea hace sus cambios sin preguntar.",
 "Manuell: Jede Änderung, die die Aufgabe anfordert, wartet auf Ihre Freigabe. Auto: Die Aufgabe nimmt ihre Änderungen ohne Rückfrage vor."),
"Nothing changes.": (
 "Rien ne change.",
 "No cambia nada.",
 "Es ändert sich nichts."),
"Next run: %date%": (
 "Prochaine exécution : %date%",
 "Próxima ejecución: %date%",
 "Nächste Ausführung: %date%"),
"Last run: %date%": (
 "Dernière exécution : %date%",
 "Última ejecución: %date%",
 "Letzte Ausführung: %date%"),
"Open the conversation": (
 "Ouvrir la conversation",
 "Abrir la conversación",
 "Unterhaltung öffnen"),
"Pause": (
 "Mettre en pause",
 "Pausar",
 "Pausieren"),
"Resume": (
 "Reprendre",
 "Reanudar",
 "Fortsetzen"),
"Delete": (
 "Supprimer",
 "Eliminar",
 "Löschen"),
"New task": (
 "Nouvelle tâche",
 "Nueva tarea",
 "Neue Aufgabe"),
"Create a scheduled task:": (
 "Créer une tâche planifiée :",
 "Crear una tarea programada:",
 "Geplante Aufgabe erstellen:"),
"Change the scheduled task \"%name%\" (id_task %id%):": (
 "Modifier la tâche planifiée « %name% » (id_task %id%) :",
 "Modificar la tarea programada \"%name%\" (id_task %id%):",
 "Die geplante Aufgabe „%name%“ ändern (id_task %id%):"),
"Delete the scheduled task %name%?": (
 "Supprimer la tâche planifiée %name% ?",
 "¿Eliminar la tarea programada %name%?",
 "Die geplante Aufgabe %name% löschen?"),
"Failed": (
 "Échec",
 "Error",
 "Fehlgeschlagen"),
"Waiting for your approval": (
 "En attente de votre accord",
 "Esperando tu aprobación",
 "Wartet auf Ihre Freigabe"),
"Monthly cap of tokens reached": (
 "Plafond mensuel de tokens atteint",
 "Límite mensual de tokens alcanzado",
 "Monatliches Token-Limit erreicht"),
"Paused: its employee can no longer run it": (
 "En pause : son employé ne peut plus l'exécuter",
 "En pausa: su empleado ya no puede ejecutarla",
 "Pausiert: sein Mitarbeiter kann sie nicht mehr ausführen"),
"The built-in assistant runs its scheduled tasks when the host of the shop calls this address. Set your host to call it with the line for a crontab, or with a cron service: one address for the shop, whatever the number of tasks.": (
 "L'assistant intégré exécute ses tâches planifiées quand l'hébergeur de la boutique appelle cette adresse. Réglez votre hébergeur pour l'appeler avec la ligne pour une crontab, ou avec un service de cron : une seule adresse pour la boutique, quel que soit le nombre de tâches.",
 "El asistente integrado ejecuta sus tareas programadas cuando el alojamiento de la tienda llama a esta dirección. Configure su alojamiento para que la llame con la línea para un crontab, o con un servicio de cron: una sola dirección para la tienda, sea cual sea el número de tareas.",
 "Der integrierte Assistent führt seine geplanten Aufgaben aus, wenn der Hoster des Shops diese Adresse aufruft. Lassen Sie Ihren Hoster sie mit der Zeile für eine Crontab oder mit einem Cron-Dienst aufrufen: eine Adresse für den Shop, unabhängig von der Anzahl der Aufgaben."),
"The address has not been called for more than three rhythms while a task is active: the tasks do not run. Check the line of the crontab, or the cron service, at your host.": (
 "L'adresse n'a pas été appelée depuis plus de trois rythmes alors qu'une tâche est active : les tâches ne s'exécutent pas. Vérifiez la ligne de la crontab, ou le service de cron, chez votre hébergeur.",
 "La dirección no se ha llamado desde hace más de tres ritmos mientras una tarea está activa: las tareas no se ejecutan. Compruebe la línea del crontab, o el servicio de cron, en su alojamiento.",
 "Die Adresse wurde seit mehr als drei Intervallen nicht aufgerufen, obwohl eine Aufgabe aktiv ist: Die Aufgaben laufen nicht. Prüfen Sie die Zeile der Crontab oder den Cron-Dienst bei Ihrem Hoster."),
"Address to call": (
 "Adresse à appeler",
 "Dirección que llamar",
 "Aufzurufende Adresse"),
"Line for a crontab": (
 "Ligne pour une crontab",
 "Línea para un crontab",
 "Zeile für eine Crontab"),
"Call every": (
 "Appeler toutes les",
 "Llamar cada",
 "Aufrufen alle"),
"%minutes% minutes": (
 "%minutes% minutes",
 "%minutes% minutos",
 "%minutes% Minuten"),
"Last call": (
 "Dernier appel",
 "Última llamada",
 "Letzter Aufruf"),
"Never": (
 "Jamais",
 "Nunca",
 "Nie"),
"The current address stops working at once, and the host will have to call the new one. Continue?": (
 "L'adresse actuelle cesse de fonctionner aussitôt, et l'hébergeur devra appeler la nouvelle. Continuer ?",
 "La dirección actual deja de funcionar de inmediato, y el alojamiento tendrá que llamar a la nueva. ¿Continuar?",
 "Die aktuelle Adresse funktioniert sofort nicht mehr, und der Hoster muss die neue aufrufen. Fortfahren?"),
"Regenerate the address": (
 "Régénérer l'adresse",
 "Regenerar la dirección",
 "Adresse neu erzeugen"),
"Choose how often the host calls among the values offered.": (
 "Choisissez la fréquence d'appel de l'hébergeur parmi les valeurs proposées.",
 "Elija la frecuencia de llamada del alojamiento entre los valores propuestos.",
 "Wählen Sie unter den angebotenen Werten, wie oft der Hoster aufruft."),
"A new address was made: the old one no longer works. Give the new one to the host.": (
 "Une nouvelle adresse a été créée : l'ancienne ne fonctionne plus. Donnez la nouvelle à l'hébergeur.",
 "Se ha creado una nueva dirección: la antigua ya no funciona. Dé la nueva al alojamiento.",
 "Eine neue Adresse wurde erstellt: Die alte funktioniert nicht mehr. Geben Sie dem Hoster die neue."),
"The address of the scheduled tasks has not been called for a long time while a task is active: the tasks do not run. Check the line of the crontab, or the cron service, at your host.": (
 "L'adresse des tâches planifiées n'a pas été appelée depuis longtemps alors qu'une tâche est active : les tâches ne s'exécutent pas. Vérifiez la ligne de la crontab, ou le service de cron, chez votre hébergeur.",
 "La dirección de las tareas programadas no se ha llamado desde hace tiempo mientras una tarea está activa: las tareas no se ejecutan. Compruebe la línea del crontab, o el servicio de cron, en su alojamiento.",
 "Die Adresse der geplanten Aufgaben wurde lange nicht aufgerufen, obwohl eine Aufgabe aktiv ist: Die Aufgaben laufen nicht. Prüfen Sie die Zeile der Crontab oder den Cron-Dienst bei Ihrem Hoster."),
"Change a module setting": (
 "Modifier un réglage du module",
 "Cambiar un ajuste del módulo",
 "Eine Moduleinstellung ändern"),
"Find a tool": (
 "Trouver un outil",
 "Buscar una herramienta",
 "Ein Werkzeug finden"),
"This profile does not exist: the employees allowed were not changed.": (
 "Ce profil n'existe pas : les employés autorisés n'ont pas été modifiés.",
 "Este perfil no existe: los empleados autorizados no se han modificado.",
 "Dieses Profil existiert nicht: Die berechtigten Mitarbeiter wurden nicht geändert."),
"Choose an embeddings provider for the memory: without one it stays as it was.": (
 "Choisissez un fournisseur d'embeddings pour la mémoire : sans lui, elle reste comme avant.",
 "Elija un proveedor de embeddings para la memoria: sin él, se queda como estaba.",
 "Wählen Sie einen Embeddings-Anbieter für das Gedächtnis: Ohne ihn bleibt es wie zuvor."),
"The embeddings provider has no key: type the Voyage key, or pick a provider of the chat. The memory stays as it was.": (
 "Le fournisseur d'embeddings n'a pas de clé : saisissez la clé Voyage, ou choisissez un fournisseur du chat. La mémoire reste comme avant.",
 "El proveedor de embeddings no tiene clave: escriba la clave de Voyage o elija un proveedor del chat. La memoria se queda como estaba.",
 "Der Embeddings-Anbieter hat keinen Schlüssel: Geben Sie den Voyage-Schlüssel ein oder wählen Sie einen Anbieter des Chats. Das Gedächtnis bleibt wie zuvor."),
"The refresh token must last longer than the access token: the two lifetimes were not changed.": (
 "Le jeton de rafraîchissement doit durer plus longtemps que le jeton d'accès : les deux durées n'ont pas été modifiées.",
 "El token de actualización debe durar más que el token de acceso: las dos duraciones no se han modificado.",
 "Das Aktualisierungstoken muss länger gültig sein als das Zugriffstoken: Die beiden Laufzeiten wurden nicht geändert."),
"The other settings were saved.": (
 "Les autres réglages ont été enregistrés.",
 "Los demás ajustes se han guardado.",
 "Die übrigen Einstellungen wurden gespeichert."),
"The memory is switched on but does not work: its embeddings provider has no key any more. Choose a provider below and save.": (
 "La mémoire est activée mais ne fonctionne pas : son fournisseur d'embeddings n'a plus de clé. Choisissez un fournisseur ci-dessous et enregistrez.",
 "La memoria está activada pero no funciona: su proveedor de embeddings ya no tiene clave. Elija un proveedor abajo y guarde.",
 "Das Gedächtnis ist eingeschaltet, funktioniert aber nicht: Sein Embeddings-Anbieter hat keinen Schlüssel mehr. Wählen Sie unten einen Anbieter und speichern Sie."),
"Sources": (
 "Sources",
 "Fuentes",
 "Quellen"),
"The assistant could not answer with web search on. Turn it off in the + menu, or allow web search for this key in the provider's console.": (
 "L'assistant n'a pas pu répondre avec la recherche en ligne. Désactivez-la dans le menu +, ou autorisez la recherche web pour cette clé dans la console du fournisseur.",
 "El asistente no ha podido responder con la búsqueda en la web activada. Desactívela en el menú +, o permita la búsqueda web para esta clave en la consola del proveedor.",
 "Der Assistent konnte mit aktivierter Websuche nicht antworten. Schalten Sie sie im Menü + aus oder erlauben Sie die Websuche für diesen Schlüssel in der Konsole des Anbieters."),
"The local assistant could not answer. Check that O'So AI Relay and your AI are running on the computer, then try again.": (
 "L'assistant local n'a pas pu répondre. Vérifiez que O'So AI Relay et votre IA tournent sur l'ordinateur, puis réessayez.",
 "El asistente local no ha podido responder. Compruebe que O'So AI Relay y su IA están funcionando en el ordenador y vuelva a intentarlo.",
 "Der lokale Assistent konnte nicht antworten. Prüfen Sie, ob O'So AI Relay und Ihre KI auf dem Computer laufen, und versuchen Sie es erneut."),
"Online": (
 "En ligne",
 "En línea",
 "Online"),
"Offline": (
 "Hors ligne",
 "Desconectado",
 "Offline"),
"Local": (
 "Local",
 "Local",
 "Lokal"),
"The link goes through O'So AI Relay, a small program that runs on your computer and calls your shop. Your shop never connects to your computer, so nothing has to be opened on your network.": (
 "La liaison passe par O'So AI Relay, un petit programme qui tourne sur votre ordinateur et appelle votre boutique. Votre boutique ne se connecte jamais à votre ordinateur : rien n'est à ouvrir sur votre réseau.",
 "El enlace pasa por O'So AI Relay, un pequeño programa que funciona en su ordenador y llama a su tienda. Su tienda nunca se conecta a su ordenador, así que no hay que abrir nada en su red.",
 "Die Verbindung läuft über O'So AI Relay, ein kleines Programm, das auf Ihrem Computer läuft und Ihren Shop aufruft. Ihr Shop verbindet sich nie mit Ihrem Computer, daher muss in Ihrem Netzwerk nichts geöffnet werden."),
"Download O'So AI Relay for your computer and run it.": (
 "Téléchargez O'So AI Relay pour votre ordinateur et lancez-le.",
 "Descargue O'So AI Relay para su ordenador y ejecútelo.",
 "Laden Sie O'So AI Relay für Ihren Computer herunter und starten Sie es."),
"Download O'So AI Relay": (
 "Télécharger O'So AI Relay",
 "Descargar O'So AI Relay",
 "O'So AI Relay herunterladen"),
"Type this code in O'So AI Relay with the address of this shop, or run this command on your computer:": (
 "Saisissez ce code dans O'So AI Relay avec l'adresse de cette boutique, ou lancez cette commande sur votre ordinateur :",
 "Introduzca este código en O'So AI Relay con la dirección de esta tienda, o ejecute este comando en su ordenador:",
 "Geben Sie diesen Code mit der Adresse dieses Shops in O'So AI Relay ein, oder führen Sie diesen Befehl auf Ihrem Computer aus:"),
"The relay is linked to %software%.": (
 "Le relais est lié à %software%.",
 "El relé está vinculado a %software%.",
 "Das Relay ist mit %software% verbunden."),
"The relay is linked.": (
 "Le relais est lié.",
 "El relé está vinculado.",
 "Das Relay ist verbunden."),
"Link O'So AI Relay": (
 "Lier O'So AI Relay",
 "Vincular O'So AI Relay",
 "O'So AI Relay verbinden"),
"Single use, valid 10 minutes. Checked automatically: nothing to click while it waits.": (
 "Usage unique, valable 10 minutes. Vérifié automatiquement : rien à cliquer pendant l'attente.",
 "Un solo uso, válido 10 minutos. Se comprueba automáticamente: no hay que hacer clic mientras espera.",
 "Einmalig, 10 Minuten gültig. Wird automatisch geprüft: Während des Wartens ist nichts zu klicken."),
"The code expired before O'So AI Relay used it.": (
 "Le code a expiré avant que O'So AI Relay ne l'utilise.",
 "El código caducó antes de que O'So AI Relay lo usara.",
 "Der Code ist abgelaufen, bevor O'So AI Relay ihn verwendet hat."),
"Retry": (
 "Réessayer",
 "Reintentar",
 "Erneut versuchen"),
"Test your AI": (
 "Tester votre IA",
 "Probar su IA",
 "Ihre KI testen"),
"Waiting for O'So AI Relay to test your AI: in the relay, type the address of your AI and click Test.": (
 "En attente du test de votre IA par O'So AI Relay : dans le relais, saisissez l'adresse de votre IA et cliquez sur Tester.",
 "Esperando a que O'So AI Relay pruebe su IA: en el relé, introduzca la dirección de su IA y haga clic en Probar.",
 "Warten, bis O'So AI Relay Ihre KI testet: Geben Sie im Relay die Adresse Ihrer KI ein und klicken Sie auf Testen."),
"Still no model able to call tools. Check that O'So AI Relay is running and that your AI passed its test, then retry.": (
 "Toujours aucun modèle capable d'appeler des outils. Vérifiez que O'So AI Relay tourne et que votre IA a réussi son test, puis réessayez.",
 "Todavía no hay ningún modelo capaz de llamar a herramientas. Compruebe que O'So AI Relay está en marcha y que su IA ha superado la prueba, y vuelva a intentarlo.",
 "Noch immer kein Modell, das Werkzeuge aufrufen kann. Prüfen Sie, ob O'So AI Relay läuft und Ihre KI den Test bestanden hat, und versuchen Sie es erneut."),
"Models able to call tools: %count%.": (
 "Modèles capables d'appeler des outils : %count%.",
 "Modelos capaces de llamar a herramientas: %count%.",
 "Modelle, die Werkzeuge aufrufen können: %count%."),
"Assistants": (
 "Assistants",
 "Asistentes",
 "Assistenten"),
"Models": (
 "Modèles",
 "Modelos",
 "Modelle"),
"Back to the assistants": (
 "Retour aux assistants",
 "Volver a los asistentes",
 "Zurück zu den Assistenten"),
"The model picked applies to this conversation. The default model is changed in the module settings.": (
 "Le modèle choisi vaut pour cette conversation. Le modèle par défaut se change dans les réglages du module.",
 "El modelo elegido vale para esta conversación. El modelo predeterminado se cambia en los ajustes del módulo.",
 "Das gewählte Modell gilt für diese Unterhaltung. Das Standardmodell wird in den Einstellungen des Moduls geändert."),
"Use": (
 "Usage",
 "Uso",
 "Verwendung"),
"Chat": (
 "Discussion",
 "Chat",
 "Chat"),
"List abandoned carts": (
 "Lister les paniers abandonnés",
 "Listar los carritos abandonados",
 "Verlassene Warenkörbe auflisten"),
"Get a cart rule": (
 "Lire une règle panier",
 "Leer una regla de carrito",
 "Eine Warenkorbregel abrufen"),
"List cart rules": (
 "Lister les règles panier",
 "Listar las reglas de carrito",
 "Warenkorbregeln auflisten"),
"Create a catalogue price rule": (
 "Créer une règle de prix catalogue",
 "Crear una regla de precios de catálogo",
 "Katalogpreisregel erstellen"),
"List catalogue price rules": (
 "Lister les règles de prix catalogue",
 "Listar las reglas de precios de catálogo",
 "Katalogpreisregeln auflisten"),
"List shop search terms": (
 "Lister les recherches de la boutique",
 "Listar las búsquedas de la tienda",
 "Suchbegriffe des Shops auflisten"),
"List products viewed but not sold": (
 "Lister les produits vus mais non vendus",
 "Listar los productos vistos pero no vendidos",
 "Angesehene, aber nicht verkaufte Produkte auflisten"),
"List products never purchased": (
 "Lister les produits jamais achetés",
 "Listar los productos nunca comprados",
 "Nie gekaufte Produkte auflisten"),
"Sales - read": (
 "Ventes - lecture",
 "Ventas - lectura",
 "Verkauf - lesen"),
"Read abandoned carts, searches, product views and promotions": (
 "Lire les paniers abandonnés, les recherches, les produits consultés et les promotions",
 "Leer los carritos abandonados, las búsquedas, los productos vistos y las promociones",
 "Verlassene Warenkörbe, Suchanfragen, angesehene Produkte und Aktionen lesen"),
"Create a cart rule": (
 "Créer une règle panier",
 "Crear una regla de carrito",
 "Eine Warenkorbregel erstellen"),
"Change a cart rule": (
 "Modifier une règle panier",
 "Modificar una regla de carrito",
 "Eine Warenkorbregel ändern"),
"Switch a cart rule on or off": (
 "Activer ou désactiver une règle panier",
 "Activar o desactivar una regla de carrito",
 "Eine Warenkorbregel aktivieren oder deaktivieren"),
"Delete a cart rule": (
 "Supprimer une règle panier",
 "Eliminar una regla de carrito",
 "Eine Warenkorbregel löschen"),
"Sales - changes": (
 "Ventes - modifications",
 "Ventas - cambios",
 "Verkauf - Änderungen"),
"Create and change cart rules and catalogue price rules": (
 "Créer et modifier les règles panier et les règles de prix catalogue",
 "Crear y modificar las reglas de carrito y las reglas de precios del catálogo",
 "Warenkorbregeln und Katalogpreisregeln erstellen und ändern"),
"Module tools - read": (
 "Outils des modules - lecture",
 "Herramientas de los módulos - lectura",
 "Werkzeuge der Module - lesen"),
"Module tools - changes": (
 "Outils des modules - modifications",
 "Herramientas de los módulos - cambios",
 "Werkzeuge der Module - Änderungen"),
"Use the read-only tools other modules of this shop provide": (
 "Utiliser les outils en lecture seule des autres modules de cette boutique",
 "Usar las herramientas de solo lectura de los demás módulos de esta tienda",
 "Die nur lesenden Werkzeuge anderer Module dieses Shops nutzen"),
"Use the tools other modules of this shop provide to change data, which runs their own code": (
 "Utiliser les outils des autres modules de cette boutique qui modifient des données, ce qui exécute leur propre code",
 "Usar las herramientas de los demás módulos de esta tienda que modifican datos, lo que ejecuta su propio código",
 "Die Werkzeuge anderer Module dieses Shops nutzen, die Daten ändern, wobei ihr eigener Code ausgeführt wird"),
"Boost sales": (
 "Booster les ventes",
 "Impulsar las ventas",
 "Verkäufe steigern"),
"Find the products, searches and carts where sales are lost, and set up promotions with the merchant's approval.": (
 "Trouver les produits, les recherches et les paniers où des ventes se perdent, et mettre en place des promotions avec l'accord du marchand.",
 "Encontrar los productos, las búsquedas y los carritos donde se pierden ventas, y crear promociones con la aprobación del comerciante.",
 "Die Produkte, Suchanfragen und Warenkörbe finden, bei denen Verkäufe verloren gehen, und Aktionen mit Zustimmung des Händlers einrichten."),
"Number of days to look back, 30 by default": (
 "Nombre de jours à remonter, 30 par défaut",
 "Número de días hacia atrás, 30 por defecto",
 "Anzahl der Tage zurück, standardmäßig 30"),
"Turn the server on, copy its address and check your setup.": (
 "Activer le serveur, copier son adresse et vérifier votre installation.",
 "Activar el servidor, copiar su dirección y comprobar su instalación.",
 "Den Server einschalten, seine Adresse kopieren und Ihre Einrichtung prüfen."),
"The tools and prompts an assistant may use on this shop.": (
 "Les outils et les prompts qu'un assistant peut utiliser sur cette boutique.",
 "Las herramientas y los prompts que un asistente puede usar en esta tienda.",
 "Die Tools und Prompts, die ein Assistent in diesem Shop nutzen darf."),
"The assistants connected to this shop, who may connect one and how they sign in.": (
 "Les assistants connectés à cette boutique, qui peut en connecter un et comment.",
 "Los asistentes conectados a esta tienda, quién puede conectar uno y cómo.",
 "Die mit diesem Shop verbundenen Assistenten, wer einen verbinden darf und wie."),
"The assistant inside your back office and the models it uses.": (
 "L'assistant de votre back-office et les modèles qu'il utilise.",
 "El asistente de su back office y los modelos que utiliza.",
 "Der Assistent in Ihrem Back Office und die Modelle, die er nutzt."),
"What the assistants did on this shop, and when.": (
 "Ce que les assistants ont fait sur cette boutique, et quand.",
 "Lo que los asistentes han hecho en esta tienda, y cuándo.",
 "Was die Assistenten in diesem Shop getan haben, und wann."),
"The guide, the updates of the module and how to reach us.": (
 "Le guide, les mises à jour du module et comment nous joindre.",
 "La guía, las actualizaciones del módulo y cómo contactarnos.",
 "Die Anleitung, die Updates des Moduls und wie Sie uns erreichen."),
"Chatbot": (
 "Chatbot",
 "Chatbot",
 "Chatbot"),
"The chat bubble that answers your customers on the shop, and where its messages go.": (
 "La bulle de discussion qui répond à vos clients sur la boutique, et où vont ses messages.",
 "La burbuja de chat que responde a sus clientes en la tienda, y adónde van sus mensajes.",
 "Die Chat-Blase, die Ihren Kunden im Shop antwortet, und wohin ihre Nachrichten gehen."),
"This name cannot be used: the chatbot keeps the one it had.": (
 "Ce nom ne peut pas être utilisé : le chatbot garde celui qu'il avait.",
 "Este nombre no se puede usar: el chatbot conserva el que tenía.",
 "Dieser Name kann nicht verwendet werden: Der Chatbot behält den bisherigen."),
"Customer": (
 "Client",
 "Cliente",
 "Kunde"),
"Open the chat": (
 "Ouvrir la discussion",
 "Abrir el chat",
 "Chat öffnen"),
"Automatic assistant": (
 "Assistant automatique",
 "Asistente automático",
 "Automatischer Assistent"),
"The chat cannot answer more today. You can write to us through the contact page.": (
 "La discussion ne peut plus répondre aujourd'hui. Vous pouvez nous écrire depuis la page de contact.",
 "El chat no puede responder más hoy. Puede escribirnos desde la página de contacto.",
 "Der Chat kann heute nicht mehr antworten. Sie können uns über die Kontaktseite schreiben."),
"See the conversation with the chatbot": (
        "Voir la conversation avec le chatbot",
        "Ver la conversación con el chatbot",
        "Unterhaltung mit dem Chatbot ansehen",
    ),
    "Answer of the team": (
 "Réponse de l'équipe",
 "Respuesta del equipo",
 "Antwort des Teams"),
"Contact page": (
 "Page de contact",
 "Página de contacto",
 "Kontaktseite"),
"Sorry, a problem occurred, please excuse the inconvenience.": (
 "Désolé, un problème est survenu, veuillez nous excuser pour la gêne occasionnée.",
 "Lo sentimos, se ha producido un problema, disculpe las molestias.",
 "Entschuldigung, es ist ein Problem aufgetreten. Bitte entschuldigen Sie die Unannehmlichkeiten."),
"Chatbot on the shop": (
 "Chatbot sur la boutique",
 "Chatbot en la tienda",
 "Chatbot im Shop"),
"None": (
 "Aucun",
 "Ninguno",
 "Keiner"),
"The name your customers see at the top of the bubble.": (
 "Le nom que vos clients voient en haut de la bulle.",
 "El nombre que sus clientes ven en la parte superior de la burbuja.",
 "Der Name, den Ihre Kunden oben in der Blase sehen."),
"Instructions": (
 "Consignes",
 "Instrucciones",
 "Anweisungen"),
"Who the chatbot is, how it speaks and what it should know, in your words. Each subject has its own block.": (
 "Qui est le chatbot, comment il parle et ce qu'il doit savoir, avec vos mots. Chaque sujet a son bloc.",
 "Quién es el chatbot, cómo habla y qué debe saber, con sus palabras. Cada tema tiene su bloque.",
 "Wer der Chatbot ist, wie er spricht und was er wissen soll, in Ihren Worten. Jedes Thema hat seinen eigenen Block."),
"Instructions of the chatbot": (
 "Consignes du chatbot",
 "Instrucciones del chatbot",
 "Anweisungen des Chatbots"),
"empty": (
 "vide",
 "vacío",
 "leer"),
"Identity": (
 "Identité",
 "Identidad",
 "Identität"),
"Who the chatbot is for your customers: its role, the trade of your shop, whether it speaks of itself as he or she. It never passes for a person, whatever is written here.": (
 "Qui est le chatbot pour vos clients : son rôle, le métier de votre boutique, s'il parle de lui au masculin ou au féminin. Il ne se fait jamais passer pour une personne, quoi que vous écriviez ici.",
 "Quién es el chatbot para sus clientes: su papel, el oficio de su tienda, si habla de sí en masculino o en femenino. Nunca se hace pasar por una persona, escriba lo que escriba aquí.",
 "Wer der Chatbot für Ihre Kunden ist: seine Rolle, das Fach Ihres Shops, ob er von sich in männlicher oder weiblicher Form spricht. Er gibt sich nie als Mensch aus, was auch immer hier steht."),
"You are the adviser of our shop, a specialist in repairs. You speak of yourself as she.": (
 "Tu es la conseillère de notre boutique, spécialiste de la réparation. Tu parles de toi au féminin.",
 "Eres la asesora de nuestra tienda, especialista en reparaciones. Hablas de ti en femenino.",
 "Du bist die Beraterin unseres Shops, Spezialistin für Reparaturen. Du sprichst von dir in weiblicher Form."),
"Tone": (
 "Ton",
 "Tono",
 "Ton"),
"How it speaks. Say what you want rather than what you do not want.": (
 "Comment il parle. Dites ce que vous voulez plutôt que ce que vous ne voulez pas.",
 "Cómo habla. Diga lo que quiere en vez de lo que no quiere.",
 "Wie er spricht. Sagen Sie, was Sie möchten, statt was Sie nicht möchten."),
"Short sentences, warm and direct. Start with the answer.": (
 "Phrases courtes, chaleureuses et directes. Commence par la réponse.",
 "Frases cortas, cálidas y directas. Empieza por la respuesta.",
 "Kurze Sätze, herzlich und direkt. Beginne mit der Antwort."),
"What to know": (
 "À savoir",
 "Lo que debe saber",
 "Was er wissen soll"),
"What your pages and your products do not say, and how to answer about it.": (
 "Ce que vos pages et vos produits ne disent pas, et comment y répondre.",
 "Lo que sus páginas y sus productos no dicen, y cómo responder sobre ello.",
 "Was Ihre Seiten und Ihre Artikel nicht sagen, und wie er darauf antwortet."),
"We repair phones in the shop, without an appointment.": (
 "Nous réparons les téléphones en magasin, sans rendez-vous.",
 "Reparamos teléfonos en la tienda, sin cita previa.",
 "Wir reparieren Telefone im Geschäft, ohne Termin."),
"What not to do": (
 "À ne pas faire",
 "Lo que no debe hacer",
 "Was er nicht tun soll"),
"What it must leave to your team or never say.": (
 "Ce qu'il doit laisser à votre équipe ou ne jamais dire.",
 "Lo que debe dejar a su equipo o no decir nunca.",
 "Was er Ihrem Team überlassen oder nie sagen soll."),
"Never estimate the price of a repair: send the customer to the shop.": (
 "N'estime jamais le prix d'une réparation : envoie le client en magasin.",
 "No estimes nunca el precio de una reparación: envía al cliente a la tienda.",
 "Schätze nie den Preis einer Reparatur: Schicke den Kunden ins Geschäft."),
"First answer, written again before the customer saw it": (
 "Première réponse, reformulée avant que le client la voie",
 "Primera respuesta, reescrita antes de que el cliente la viera",
 "Erste Antwort, neu geschrieben, bevor der Kunde sie sah"),
"Words to avoid": (
 "Mots à éviter",
 "Palabras que evitar",
 "Zu vermeidende Wörter"),
"Words or phrases, one per line or between commas. The module looks for them in each answer; when it finds one, the answer is written again before the customer sees it, as set below. Write each form: sorry, I apologise.": (
 "Mots ou expressions, un par ligne ou séparés par des virgules. Le module les cherche dans chaque réponse ; s'il en trouve un, la réponse est reformulée avant que le client la voie, selon les réglages ci-dessous. Écrivez chaque forme : désolé, désolée, je m'excuse.",
 "Palabras o expresiones, una por línea o separadas por comas. El módulo las busca en cada respuesta; si encuentra una, la respuesta se reescribe antes de que el cliente la vea, según los ajustes de abajo. Escriba cada forma: lo siento, disculpe.",
 "Wörter oder Ausdrücke, je Zeile einer oder durch Kommas getrennt. Das Modul sucht sie in jeder Antwort; findet es einen, wird die Antwort neu geschrieben, bevor der Kunde sie sieht, nach den Einstellungen unten. Schreiben Sie jede Form: tut mir leid, Entschuldigung."),
"switched off": (
 "désactivé",
 "desactivado",
 "ausgeschaltet"),
"Write the answer again": (
 "Reformuler la réponse",
 "Reescribir la respuesta",
 "Antwort neu schreiben"),
"On Yes, an answer that holds one of these words is written again before the customer sees it: one more call to the assistant, with that message alone. On No, it is shown as it is.": (
 "Sur Oui, une réponse qui contient un de ces mots est reformulée avant que le client la voie : un appel de plus à l'assistant, avec ce seul message. Sur Non, elle est affichée telle quelle.",
 "En Sí, una respuesta que contiene una de estas palabras se reescribe antes de que el cliente la vea: una llamada más al asistente, solo con ese mensaje. En No, se muestra tal cual.",
 "Bei Ja wird eine Antwort mit einem dieser Wörter neu geschrieben, bevor der Kunde sie sieht: ein weiterer Aufruf des Assistenten, nur mit dieser Nachricht. Bei Nein wird sie unverändert angezeigt."),
"Written again by": (
 "Reformulée par",
 "Reescrita por",
 "Neu geschrieben von"),
"Model that writes it again": (
 "Modèle qui reformule",
 "Modelo que la reescribe",
 "Modell, das sie neu schreibt"),
"sorry, I apologise": (
 "désolé, désolée, je m'excuse",
 "lo siento, disculpe",
 "tut mir leid, Entschuldigung"),
"What it may do": (
 "Ce qu'il peut faire",
 "Lo que puede hacer",
 "Was er tun darf"),
"Limits": (
 "Limites",
 "Límites",
 "Grenzen"),
"Tokens per conversation": (
 "Tokens par conversation",
 "Tokens por conversación",
 "Tokens pro Unterhaltung"),
"The most one conversation may spend, whatever its length. 0 for no limit.": (
 "Le maximum qu'une conversation peut dépenser, quelle que soit sa longueur. 0 pour aucune limite.",
 "El máximo que puede gastar una conversación, sea cual sea su longitud. 0 para ningún límite.",
 "Das Höchste, was eine Unterhaltung verbrauchen darf, unabhängig von ihrer Länge. 0 für keine Grenze."),
"Tokens per customer, over 24 hours": (
 "Tokens par client, sur 24 heures",
 "Tokens por cliente, en 24 horas",
 "Tokens pro Kunde, über 24 Stunden"),
"The most one customer, or one visitor by his browser, may spend over the last 24 hours, all his conversations together. 0 for no limit.": (
 "Le maximum qu'un client, ou un visiteur par son navigateur, peut dépenser sur les dernières 24 heures, toutes ses conversations ensemble. 0 pour aucune limite.",
 "El máximo que puede gastar un cliente, o un visitante por su navegador, en las últimas 24 horas, todas sus conversaciones juntas. 0 para ningún límite.",
 "Das Höchste, was ein Kunde oder ein Besucher über seinen Browser in den letzten 24 Stunden verbrauchen darf, alle seine Unterhaltungen zusammen. 0 für keine Grenze."),
"Tokens per day for the shop": (
 "Tokens par jour pour la boutique",
 "Tokens por día para la tienda",
 "Tokens pro Tag für den Shop"),
"The most the chatbot may spend over the last 24 hours, every conversation together. 0 for no limit.": (
 "Le maximum que le chatbot peut dépenser sur les dernières 24 heures, toutes les conversations ensemble. 0 pour aucune limite.",
 "El máximo que puede gastar el chatbot en las últimas 24 horas, todas las conversaciones juntas. 0 para ningún límite.",
 "Das Höchste, was der Chatbot in den letzten 24 Stunden verbrauchen darf, alle Unterhaltungen zusammen. 0 für keine Grenze."),
"Used over the last 24 hours: %count% tokens": (
 "Utilisé sur les dernières 24 heures : %count% tokens",
 "Usado en las últimas 24 horas: %count% tokens",
 "In den letzten 24 Stunden verbraucht: %count% Tokens"),
"A limit of tokens is a whole number, 0 for no limit: the chatbot keeps the one it had.": (
 "Une limite de tokens est un nombre entier, 0 pour aucune limite : le chatbot garde celle qu'il avait.",
 "Un límite de tokens es un número entero, 0 para ningún límite: el chatbot conserva el que tenía.",
 "Eine Token-Grenze ist eine ganze Zahl, 0 für keine Grenze: Der Chatbot behält die bisherige."),
"Shop pages and contact details": (
 "Pages de la boutique et coordonnées",
 "Páginas de la tienda y datos de contacto",
 "Shop-Seiten und Kontaktdaten"),
"Where the messages go": (
 "Où vont les messages",
 "Adónde van los mensajes",
 "Wohin die Nachrichten gehen"),
"The contact of Customer Service that receives what the chatbot hands over to a person.": (
 "Le contact du SAV qui reçoit ce que le chatbot transmet à une personne.",
 "El contacto del Servicio al cliente que recibe lo que el chatbot transmite a una persona.",
 "Der Kontakt des Kundenservice, der erhält, was der Chatbot an eine Person weitergibt."),
"The first contact of the shop": (
 "Le premier contact de la boutique",
 "El primer contacto de la tienda",
 "Der erste Kontakt des Shops"),
"Privacy policy": (
 "Politique de confidentialité",
 "Política de privacidad",
 "Datenschutzerklärung"),
"The page the bubble links to so your customers know what is kept of their messages.": (
 "La page vers laquelle la bulle renvoie pour que vos clients sachent ce qui est gardé de leurs messages.",
 "La página a la que enlaza la burbuja para que sus clientes sepan qué se conserva de sus mensajes.",
 "Die Seite, auf die die Blase verlinkt, damit Ihre Kunden wissen, was von ihren Nachrichten aufbewahrt wird."),
"No link": (
 "Aucun lien",
 "Ningún enlace",
 "Kein Link"),
"Delete a script of a child theme": (
 "Supprimer un script d'un thème enfant",
 "Eliminar un script de un tema hijo",
 "Ein Skript eines Child-Themes löschen"),
"Delete a stylesheet of a child theme": (
 "Supprimer une feuille de style d'un thème enfant",
 "Eliminar una hoja de estilo de un tema hijo",
 "Ein Stylesheet eines Child-Themes löschen"),
"List what a child theme changes": (
 "Lister ce que change un thème enfant",
 "Listar lo que cambia un tema hijo",
 "Auflisten, was ein Child-Theme ändert"),
"List the files of a child theme": (
 "Lister les fichiers d'un thème enfant",
 "Listar los archivos de un tema hijo",
 "Die Dateien eines Child-Themes auflisten"),
"List the templates of a child theme": (
 "Lister les modèles d'un thème enfant",
 "Listar las plantillas de un tema hijo",
 "Die Templates eines Child-Themes auflisten"),
"List the e-mail themes": (
 "Lister les thèmes d'e-mails",
 "Listar los temas de los correos electrónicos",
 "Die E-Mail-Themes auflisten"),
"Choose the e-mail theme": (
 "Choisir le thème des e-mails",
 "Elegir el tema de los correos electrónicos",
 "Das E-Mail-Theme auswählen"),
"Generate the e-mails": (
 "Générer les e-mails",
 "Generar los correos electrónicos",
 "Die E-Mails generieren"),
"List the e-mails of a child theme": (
 "Lister les e-mails d'un thème enfant",
 "Listar los correos electrónicos de un tema hijo",
 "Die E-Mails eines Child-Themes auflisten"),
"Write an e-mail of a child theme": (
 "Modifier un e-mail d'un thème enfant",
 "Cambiar un correo electrónico de un tema hijo",
 "Eine E-Mail eines Child-Themes ändern"),
"Give an e-mail back to the shop": (
 "Rendre un e-mail à la boutique",
 "Devolver un correo electrónico a la tienda",
 "Eine E-Mail an den Shop zurückgeben"),
"Read an e-mail of a child theme": (
 "Lire un e-mail d'un thème enfant",
 "Leer un correo electrónico de un tema hijo",
 "Eine E-Mail eines Child-Themes lesen"),
"Read a template of a child theme": (
 "Lire un modèle d'un thème enfant",
 "Leer una plantilla de un tema hijo",
 "Ein Template eines Child-Themes lesen"),
"Give a template back to the parent theme": (
 "Rendre un modèle au thème parent",
 "Devolver una plantilla al tema padre",
 "Ein Template an das Parent-Theme zurückgeben"),
"Change a template of a child theme": (
 "Modifier un modèle d'un thème enfant",
 "Modificar una plantilla de un tema hijo",
 "Ein Template eines Child-Themes ändern"),
"Write an image or a font of a child theme": (
 "Écrire une image ou une police d'un thème enfant",
 "Escribir una imagen o una fuente de un tema hijo",
 "Ein Bild oder eine Schriftart eines Child-Themes schreiben"),
"Delete a file of a child theme": (
 "Supprimer un fichier d'un thème enfant",
 "Eliminar un archivo de un tema hijo",
 "Eine Datei eines Child-Themes löschen"),
"The chatbot answers again after": (
 "Le chatbot répond de nouveau après",
 "El chatbot vuelve a responder después de",
 "Der Chatbot antwortet wieder nach"),
"Once your team has answered a customer in Customer Service, the chatbot stays silent in that conversation and each message of the customer goes to your team. It answers again when your team has written nothing for this long.": (
 "Dès que votre équipe a répondu à un client dans le Service client, le chatbot se tait dans cette conversation et chaque message du client part vers votre équipe. Il répond de nouveau quand votre équipe n'a rien écrit pendant cette durée.",
 "En cuanto su equipo responde a un cliente en el Servicio al cliente, el chatbot guarda silencio en esa conversación y cada mensaje del cliente llega a su equipo. Vuelve a responder cuando su equipo no ha escrito nada durante este tiempo.",
 "Sobald Ihr Team einem Kunden im Kundenservice geantwortet hat, schweigt der Chatbot in dieser Unterhaltung, und jede Nachricht des Kunden geht an Ihr Team. Er antwortet wieder, wenn Ihr Team so lange nichts geschrieben hat."),
"1 hour": (
 "1 heure",
 "1 hora",
 "1 Stunde"),
"%hours% hours": (
 "%hours% heures",
 "%hours% horas",
 "%hours% Stunden"),
"Our team has your message and answers you here.": (
 "Notre équipe a bien reçu votre message et vous répond ici.",
 "Nuestro equipo ha recibido su mensaje y le responde aquí.",
 "Unser Team hat Ihre Nachricht erhalten und antwortet Ihnen hier."),
"My requests": (
 "Mes demandes",
 "Mis solicitudes",
 "Meine Anfragen"),
"New request": (
 "Nouvelle demande",
 "Nueva solicitud",
 "Neue Anfrage"),
"Back to the chat": (
 "Retour au chat",
 "Volver al chat",
 "Zurück zum Chat"),
"You have no request yet.": (
 "Vous n'avez pas encore de demande.",
 "Todavía no tiene ninguna solicitud.",
 "Sie haben noch keine Anfrage."),
"With our team": (
 "Chez notre équipe",
 "Con nuestro equipo",
 "Bei unserem Team"),
"Our team answered": (
 "Notre équipe a répondu",
 "Nuestro equipo ha respondido",
 "Unser Team hat geantwortet"),
"Move up by": (
 "Remonter de",
 "Subir",
 "Nach oben verschieben um"),
"The chat already moves above another button of your shop that takes its corner, such as a cookie icon or a back to top arrow. Add pixels here when one still sits under it.": (
 "Le chat se place déjà au-dessus d'un autre bouton de votre boutique qui occupe son coin, comme une icône de cookies ou une flèche de retour en haut. Ajoutez des pixels ici quand l'un d'eux reste dessous.",
 "El chat ya se coloca encima de otro botón de su tienda que ocupa su esquina, como un icono de cookies o una flecha para volver arriba. Añada píxeles aquí cuando alguno siga quedando debajo.",
 "Der Chat rückt bereits über eine andere Schaltfläche Ihres Shops, die seine Ecke belegt, etwa ein Cookie-Symbol oder einen Pfeil nach oben. Fügen Sie hier Pixel hinzu, wenn eine noch darunter liegt."),
"Move away from the edge by": (
 "Écarter du bord de",
 "Separar del borde",
 "Vom Rand abrücken um"),
"The conversations of your customers with the chatbot, the most recent first. A conversation is kept %months% months after its last message.": (
 "Les conversations de vos clients avec le chatbot, les plus récentes d'abord. Une conversation est conservée %months% mois après son dernier message.",
 "Las conversaciones de sus clientes con el chatbot, las más recientes primero. Una conversación se conserva %months% meses después de su último mensaje.",
 "Die Unterhaltungen Ihrer Kunden mit dem Chatbot, die neuesten zuerst. Eine Unterhaltung wird %months% Monate nach ihrer letzten Nachricht aufbewahrt."),
"Line under the name": (
 "Ligne sous le nom",
 "Línea bajo el nombre",
 "Zeile unter dem Namen"),
"The words under the name at the top of the bubble, written once per language: Automatic assistant until you change them.": (
 "Les mots sous le nom, en haut de la bulle, écrits une fois par langue : Assistant automatique tant que vous ne les changez pas.",
 "Las palabras bajo el nombre, en la parte superior de la burbuja, escritas una vez por idioma: Asistente automático mientras no las cambie.",
 "Die Worte unter dem Namen oben in der Blase, einmal pro Sprache geschrieben: Automatischer Assistent, solange Sie sie nicht ändern."),
"Line at the bottom of the chat": (
 "Ligne en bas du chat",
 "Línea al pie del chat",
 "Zeile am unteren Rand des Chats"),
"The sentence under the field where your customers write, once per language. In your words, it must still tell them that the answers are automatic. Emptied, it is the one of the module again.": (
 "La phrase sous le champ où vos clients écrivent, une fois par langue. Avec vos mots, elle doit toujours leur dire que les réponses sont automatiques. Vidée, elle redevient celle du module.",
 "La frase bajo el campo donde escriben sus clientes, una vez por idioma. Con sus palabras, debe seguir diciéndoles que las respuestas son automáticas. Si la vacía, vuelve a ser la del módulo.",
 "Der Satz unter dem Feld, in das Ihre Kunden schreiben, einmal pro Sprache. In Ihren Worten muss er ihnen weiterhin sagen, dass die Antworten automatisch sind. Geleert ist es wieder der Satz des Moduls."),
"Keep the conversations": (
 "Conserver les conversations",
 "Conservar las conversaciones",
 "Unterhaltungen aufbewahren"),
"How long a conversation is kept after its last message, then deleted. Keep it long enough to answer a claim about an order. Twelve months at most.": (
 "Combien de temps une conversation est gardée après son dernier message, puis supprimée. Gardez-la assez longtemps pour répondre à une réclamation sur une commande. Douze mois au plus.",
 "Cuánto tiempo se guarda una conversación tras su último mensaje, antes de borrarse. Guárdela lo suficiente para responder a una reclamación sobre un pedido. Doce meses como máximo.",
 "Wie lange eine Unterhaltung nach ihrer letzten Nachricht aufbewahrt und dann gelöscht wird. Bewahren Sie sie lange genug auf, um auf eine Reklamation zu einer Bestellung zu antworten. Höchstens zwölf Monate."),
"1 month": (
 "1 mois",
 "1 mes",
 "1 Monat"),
"%months% months": (
 "%months% mois",
 "%months% meses",
 "%months% Monate"),
"Tokens used in the last 30 days: %count%": (
 "Tokens utilisés sur les 30 derniers jours : %count%",
 "Tokens usados en los últimos 30 días: %count%",
 "In den letzten 30 Tagen verbrauchte Tokens: %count%"),
"The 100 most recent of %total% conversations.": (
 "Les 100 plus récentes sur %total% conversations.",
 "Las 100 más recientes de %total% conversaciones.",
 "Die 100 neuesten von %total% Unterhaltungen."),
"No conversation with the chatbot and no marketing e-mail kept for this customer.": (
 "Aucune conversation avec le chatbot et aucun e-mail marketing conservés pour ce client.",
 "Ninguna conversación con el chatbot ni ningún correo de marketing conservados para este cliente.",
 "Keine Unterhaltung mit dem Chatbot und keine Marketing-E-Mail für diesen Kunden gespeichert."),
"No conversation yet.": (
 "Aucune conversation pour l'instant.",
 "Ninguna conversación por ahora.",
 "Noch keine Unterhaltung."),
"Conversation": (
 "Conversation",
 "Conversación",
 "Unterhaltung"),
"Last message": (
 "Dernier message",
 "Último mensaje",
 "Letzte Nachricht"),
"Language": (
 "Langue",
 "Idioma",
 "Sprache"),
"Messages": (
 "Messages",
 "Mensajes",
 "Nachrichten"),
"Message": (
 "Message",
 "Mensaje",
 "Nachricht"),
"Tokens": (
 "Tokens",
 "Tokens",
 "Tokens"),
"From": (
 "De",
 "De",
 "Von"),
"Visitor": (
 "Visiteur",
 "Visitante",
 "Besucher"),
"Customer Service": (
 "SAV",
 "Servicio al cliente",
 "Kundenservice"),
"See the thread": (
 "Voir le fil de discussion",
 "Ver el hilo",
 "Verlauf anzeigen"),
"Welcome and questions": (
 "Accueil et questions",
 "Bienvenida y preguntas",
 "Begrüßung und Fragen"),
"What a customer reads when the chat opens, and the questions he can pick with one click. Each kind of page has its own; the texts of All pages are read on the others and wherever a field is empty.": (
 "Ce qu'un client lit quand le chat s'ouvre, et les questions qu'il peut choisir en un clic. Chaque type de page a les siennes ; les textes de Toutes les pages sont lus sur les autres et partout où un champ est vide.",
 "Lo que lee un cliente cuando se abre el chat, y las preguntas que puede elegir con un clic. Cada tipo de página tiene las suyas; los textos de Todas las páginas se leen en las demás y donde un campo esté vacío.",
 "Was ein Kunde liest, wenn sich der Chat öffnet, und die Fragen, die er mit einem Klick wählen kann. Jede Art von Seite hat eigene; die Texte von Alle Seiten erscheinen auf den übrigen und überall, wo ein Feld leer ist."),
"Page of the shop": (
 "Page de la boutique",
 "Página de la tienda",
 "Seite des Shops"),
"All pages": (
 "Toutes les pages",
 "Todas las páginas",
 "Alle Seiten"),
"Words that change by themselves": (
 "Mots qui changent tout seuls",
 "Palabras que cambian solas",
 "Wörter, die sich von selbst ändern"),
"Click one to write it where the cursor is: the shop puts the real name in its place. A question that names what the page does not have is not shown there.": (
 "Cliquez sur un mot pour l'écrire à l'endroit du curseur : la boutique met le vrai nom à sa place. Une question qui nomme ce que la page n'a pas n'y est pas affichée.",
 "Haga clic en una para escribirla donde está el cursor: la tienda pone el nombre real en su lugar. Una pregunta que nombra lo que la página no tiene no se muestra en ella.",
 "Klicken Sie auf eines, um es an der Stelle des Cursors einzufügen: Der Shop setzt den echten Namen ein. Eine Frage, die etwas nennt, was die Seite nicht hat, wird dort nicht angezeigt."),
"What a customer reads when he opens the chat on this page. Empty: the text of All pages.": (
 "Ce qu'un client lit quand il ouvre le chat sur cette page. Vide : le texte de Toutes les pages.",
 "Lo que lee un cliente cuando abre el chat en esta página. Vacío: el texto de Todas las páginas.",
 "Was ein Kunde liest, wenn er den Chat auf dieser Seite öffnet. Leer: der Text von Alle Seiten."),
"The questions a customer can pick on this page, one per line, four at most. Empty: the questions of All pages.": (
 "Les questions qu'un client peut choisir sur cette page, une par ligne, quatre au maximum. Vide : les questions de Toutes les pages.",
 "Las preguntas que un cliente puede elegir en esta página, una por línea, cuatro como máximo. Vacío: las preguntas de Todas las páginas.",
 "Die Fragen, die ein Kunde auf dieser Seite wählen kann, eine pro Zeile, höchstens vier. Leer: die Fragen von Alle Seiten."),
"Several requests": (
 "Plusieurs demandes",
 "Varias solicitudes",
 "Mehrere Anfragen"),
"On Yes, a customer starts another request beside the one he has, and finds them all under My requests. On No, he has one conversation, which goes on by itself in a new one when it reaches its limit of tokens.": (
 "Sur Oui, un client ouvre une autre demande à côté de celle qu'il a, et les retrouve toutes dans Mes demandes. Sur Non, il a une seule conversation, qui continue toute seule dans une nouvelle quand elle atteint sa limite de tokens.",
 "En Sí, un cliente abre otra solicitud además de la que tiene, y las encuentra todas en Mis solicitudes. En No, tiene una sola conversación, que continúa sola en una nueva cuando alcanza su límite de tokens.",
 "Bei Ja eröffnet ein Kunde eine weitere Anfrage neben der vorhandenen und findet alle unter Meine Anfragen. Bei Nein hat er eine einzige Unterhaltung, die von selbst in einer neuen weitergeht, wenn sie ihr Token-Limit erreicht."),
"Limits and team": (
 "Limites et équipe",
 "Límites y equipo",
 "Limits und Team"),
"Name of the shop": (
 "Nom de la boutique",
 "Nombre de la tienda",
 "Name des Shops"),
"Name of the product": (
 "Nom du produit",
 "Nombre del producto",
 "Name des Produkts"),
"Name of the category": (
 "Nom de la catégorie",
 "Nombre de la categoría",
 "Name der Kategorie"),
"Example category": (
 "Catégorie d'exemple",
 "Categoría de ejemplo",
 "Beispielkategorie"),
"Name of the brand": (
 "Nom de la marque",
 "Nombre de la marca",
 "Name der Marke"),
"Example brand": (
 "Marque d'exemple",
 "Marca de ejemplo",
 "Beispielmarke"),
"Name of the supplier": (
 "Nom du fournisseur",
 "Nombre del proveedor",
 "Name des Lieferanten"),
"Example supplier": (
 "Fournisseur d'exemple",
 "Proveedor de ejemplo",
 "Beispiellieferant"),
"Words searched": (
 "Mots recherchés",
 "Palabras buscadas",
 "Gesuchte Wörter"),
"blue mug": (
 "mug bleu",
 "taza azul",
 "blaue Tasse"),
"Title of the page": (
 "Titre de la page",
 "Título de la página",
 "Titel der Seite"),
"Example page": (
 "Page d'exemple",
 "Página de ejemplo",
 "Beispielseite"),
"Home page": (
 "Page d'accueil",
 "Página de inicio",
 "Startseite"),
"Category": (
 "Catégorie",
 "Categoría",
 "Kategorie"),
"Product page": (
 "Fiche produit",
 "Página de producto",
 "Produktseite"),
"Search results": (
 "Résultats de recherche",
 "Resultados de búsqueda",
 "Suchergebnisse"),
"Brand": (
 "Marque",
 "Marca",
 "Marke"),
"Supplier": (
 "Fournisseur",
 "Proveedor",
 "Lieferant"),
"Prices drop": (
 "Promotions",
 "Ofertas",
 "Angebote"),
"New products": (
 "Nouveaux produits",
 "Novedades",
 "Neue Produkte"),
"Best sales": (
 "Meilleures ventes",
 "Más vendidos",
 "Bestseller"),
"Cart": (
 "Panier",
 "Carrito",
 "Warenkorb"),
"Order confirmed": (
 "Commande confirmée",
 "Pedido confirmado",
 "Bestellung bestätigt"),
"Customer account": (
 "Compte client",
 "Cuenta de cliente",
 "Kundenkonto"),
"Content page": (
 "Page de contenu",
 "Página de contenido",
 "Inhaltsseite"),
"Stores": (
 "Magasins",
 "Tiendas",
 "Filialen"),
"Page not found": (
 "Page introuvable",
 "Página no encontrada",
 "Seite nicht gefunden"),
"A question about your order?": (
 "Une question sur votre commande ?",
 "¿Alguna pregunta sobre su pedido?",
 "Eine Frage zu Ihrer Bestellung?"),
"A question about your orders?": (
 "Une question sur vos commandes ?",
 "¿Alguna pregunta sobre sus pedidos?",
 "Eine Frage zu Ihren Bestellungen?"),
"A question before you order?": (
 "Une question avant de commander ?",
 "¿Alguna pregunta antes de hacer su pedido?",
 "Eine Frage vor der Bestellung?"),
"Ask me your questions about %product%.": (
 "Posez-moi vos questions sur %product%.",
 "Hágame sus preguntas sobre %product%.",
 "Stellen Sie mir Ihre Fragen zu %product%."),
"Can I still change my order?": (
 "Puis-je encore modifier ma commande ?",
 "¿Puedo modificar todavía mi pedido?",
 "Kann ich meine Bestellung noch ändern?"),
"Can you sum up the page %page%?": (
 "Pouvez-vous me résumer la page %page% ?",
 "¿Puede resumirme la página %page%?",
 "Können Sie mir die Seite %page% zusammenfassen?"),
"Help me choose in %category%.": (
 "Aidez-moi à choisir dans %category%.",
 "Ayúdeme a elegir en %category%.",
 "Helfen Sie mir bei der Auswahl in %category%."),
"Help me find %search%.": (
 "Aidez-moi à trouver %search%.",
 "Ayúdeme a encontrar %search%.",
 "Helfen Sie mir, %search% zu finden."),
"Help me find a product.": (
 "Aidez-moi à trouver un produit.",
 "Ayúdeme a encontrar un producto.",
 "Helfen Sie mir, ein Produkt zu finden."),
"How can I contact you?": (
 "Comment vous contacter ?",
 "¿Cómo puedo contactarles?",
 "Wie kann ich Sie erreichen?"),
"How can I follow my order?": (
 "Comment suivre ma commande ?",
 "¿Cómo puedo seguir mi pedido?",
 "Wie kann ich meine Bestellung verfolgen?"),
"How much does it cost to have %product% delivered?": (
 "Combien coûte la livraison de %product% ?",
 "¿Cuánto cuesta el envío de %product%?",
 "Wie viel kostet der Versand von %product%?"),
"How much does the delivery of my cart cost?": (
 "Combien coûte la livraison de mon panier ?",
 "¿Cuánto cuesta el envío de mi carrito?",
 "Wie viel kostet der Versand meines Warenkorbs?"),
"I can help you choose in %category%.": (
 "Je peux vous aider à choisir dans %category%.",
 "Puedo ayudarle a elegir en %category%.",
 "Ich kann Ihnen bei der Auswahl in %category% helfen."),
"I may have the answer right away.": (
 "J'ai peut-être la réponse tout de suite.",
 "Quizá tenga la respuesta ahora mismo.",
 "Vielleicht habe ich die Antwort sofort."),
"Is %product% in stock?": (
 "%product% est-il en stock ?",
 "¿Está disponible %product%?",
 "Ist %product% auf Lager?"),
"Not finding what you are looking for? Describe it to me.": (
 "Vous ne trouvez pas ce que vous cherchez ? Décrivez-le-moi.",
 "¿No encuentra lo que busca? Descríbamelo.",
 "Sie finden nicht, was Sie suchen? Beschreiben Sie es mir."),
"This page no longer exists, but I can help you find what you are looking for.": (
 "Cette page n'existe plus, mais je peux vous aider à trouver ce que vous cherchez.",
 "Esta página ya no existe, pero puedo ayudarle a encontrar lo que busca.",
 "Diese Seite gibt es nicht mehr, aber ich kann Ihnen helfen, das Gesuchte zu finden."),
"Until when do your offers last?": (
 "Jusqu'à quand durent vos promotions ?",
 "¿Hasta cuándo duran sus ofertas?",
 "Bis wann gelten Ihre Angebote?"),
"What are your current offers?": (
 "Quelles sont vos promotions en ce moment ?",
 "¿Qué ofertas tienen ahora mismo?",
 "Welche Angebote haben Sie zurzeit?"),
"What are your opening hours?": (
 "Quels sont vos horaires d'ouverture ?",
 "¿Cuál es su horario de apertura?",
 "Wie sind Ihre Öffnungszeiten?"),
"What is missing from my cart for free delivery?": (
 "Que manque-t-il à mon panier pour la livraison gratuite ?",
 "¿Qué le falta a mi carrito para el envío gratis?",
 "Was fehlt meinem Warenkorb für den kostenlosen Versand?"),
"What is the cheapest %brand% product?": (
 "Quel est le produit %brand% le moins cher ?",
 "¿Cuál es el producto %brand% más barato?",
 "Welches ist das günstigste Produkt von %brand%?"),
"What is the cheapest product in %category%?": (
 "Quel est le produit le moins cher dans %category% ?",
 "¿Cuál es el producto más barato en %category%?",
 "Welches ist das günstigste Produkt in %category%?"),
"When will I receive my order?": (
 "Quand vais-je recevoir ma commande ?",
 "¿Cuándo recibiré mi pedido?",
 "Wann erhalte ich meine Bestellung?"),
"Where are your stores?": (
 "Où se trouvent vos magasins ?",
 "¿Dónde están sus tiendas?",
 "Wo sind Ihre Filialen?"),
"Where do I find my invoices?": (
 "Où trouver mes factures ?",
 "¿Dónde encuentro mis facturas?",
 "Wo finde ich meine Rechnungen?"),
"Which %brand% products do you have?": (
 "Quels produits %brand% avez-vous ?",
 "¿Qué productos de %brand% tienen?",
 "Welche Produkte von %brand% haben Sie?"),
"Which %supplier% products do you have?": (
 "Quels produits %supplier% avez-vous ?",
 "¿Qué productos de %supplier% tienen?",
 "Welche Produkte von %supplier% haben Sie?"),
}
LANGS = [("fr-FR", 0), ("es-ES", 1), ("de-DE", 2)]
BASE = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "translations")

def unit(src, target):
    return (
        "    <!-- %s -->\n"
        "    <trans-unit id=\"%s\" resname=\"%s\">\n"
        "      <source>%s</source>\n"
        "      <target>%s</target>\n"
        "    </trans-unit>\n"
    ) % (
        html.escape(src, quote=False),
        hashlib.md5(src.encode("utf-8")).hexdigest(),
        html.escape(src, quote=True),
        html.escape(src, quote=False),
        html.escape(target, quote=False),
    )

def write(locale, index):
    body = "".join(unit(src, values[index]) for src, values in T.items())
    xliff = (
        '<?xml version="1.0" encoding="UTF-8"?>\n'
        '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">\n'
        '  <file original="ModulesSomcpAdmin" source-language="en-US" target-language="%s" datatype="plaintext">\n'
        "    <body>\n%s    </body>\n"
        "  </file>\n"
        "</xliff>\n"
    ) % (locale, body)
    path = os.path.join(BASE, locale, "ModulesSomcpAdmin.%s.xlf" % locale)
    with open(path, "w", encoding="utf-8") as handle:
        handle.write(xliff)
    return path

def write_source():
    body = "".join(unit(src, src) for src in T)
    xliff = (
        '<?xml version="1.0" encoding="UTF-8"?>\n'
        '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">\n'
        '  <file original="ModulesSomcpAdmin" source-language="en-US" target-language="en-US" datatype="plaintext">\n'
        "    <body>\n%s    </body>\n"
        "  </file>\n"
        "</xliff>\n"
    ) % body
    path = os.path.join(BASE, "en-US", "ModulesSomcpAdmin.en-US.xlf")
    with open(path, "w", encoding="utf-8") as handle:
        handle.write(xliff)
    return path

if __name__ == "__main__":
    written = [write_source()] + [write(locale, index) for locale, index in LANGS]
    print(json.dumps({"strings": len(T), "files": written}, indent=1))
