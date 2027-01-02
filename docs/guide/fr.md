---
title: Guide d'utilisation
subtitle: Connectez Claude, ChatGPT et d'autres assistants IA à votre boutique PrestaShop.
---

## Prérequis <a id="requirements"></a>

| | |
|---|---|
| PrestaShop | 8.0 à 9.x |
| PHP | 8.1 ou plus récent, avec cURL |
| Adresse | HTTPS, joignable depuis Internet |
| URL simplifiées | Activées : **Paramètres de la boutique > Trafic et SEO > URL simplifiée** |
| Emplacement | Racine d'un domaine ou d'un sous-domaine, pas un sous-dossier |
| Multiboutique | Pris en charge |

## Installation <a id="installation"></a>

![L'envoi du module](images/fr/01-upload.png)

### Étape 1 - Envoyer le module

**Modules > Gestionnaire de modules > Installer un module** ①, puis déposez `OSo-MCP-Server-X.Y.Z.zip` ②.

### Étape 2 - Ouvrir les réglages

**Configurer**. Les réglages sont dans **Paramètres de la boutique > Serveur MCP**, qui s'ouvre sur une carte par page : cliquez sur une carte ① pour ouvrir sa page. En haut de chaque page, **Menu** revient aux cartes et les icônes mènent droit à une autre page. Le même bouton **Menu** est en bas.

![Paramètres de la boutique > Serveur MCP](images/fr/19-cards.png)

Pour mettre à jour plus tard, envoyez le nouveau zip de la même façon. Les réglages sont conservés.

## Configuration <a id="configuration"></a>

![Paramètres de la boutique > Serveur MCP > Configuration](images/fr/02-config.png)

### Étape 1 - Activer le serveur

**Paramètres de la boutique > Serveur MCP > Configuration > Activer le serveur MCP** ① : **Oui**.

Le désactiver coupe d'un coup tous les assistants connectés.

### Étape 2 - Copier l'adresse

**Paramètres de la boutique > Serveur MCP > Configuration > Adresse à donner à votre assistant > Copier** ②.

### Étape 3 - Lancer le diagnostic <a id="diagnostic"></a>

**Paramètres de la boutique > Serveur MCP > Configuration > Lancer le diagnostic** ③.

- coche : tout va bien
- avertissement : les assistants fonctionnent encore, lisez le message
- croix : aucun assistant ne peut se connecter, le message dit comment corriger

![La ligne Page de connexion tant que la page de consentement est fermée](images/fr/03-diag-off.png)

La ligne **Page de connexion** ① affiche un avertissement tant que la page de consentement est fermée. C'est le réglage d'origine. **Aller au réglage** ② l'ouvre.

### Facultatif - Laisser les agents trouver le serveur <a id="announce"></a>

**Paramètres de la boutique > Serveur MCP > Configuration > Annoncer le serveur aux agents** : **Non** par défaut.

| Réglé sur | Ce qui se passe |
|---|---|
| **Non** | Rien ne dit à un inconnu que votre boutique a un serveur MCP |
| **Oui** | Votre domaine publie une MCP Server Card et un catalogue IA, et chaque page de votre boutique y renvoie, ainsi qu'à votre llms.txt |

- Tout le monde peut lire ces documents. Ils nomment ce module, sa version et l'adresse du serveur.
- Se connecter demande toujours un employé et son accord.
- Il faut les URL simplifiées et une boutique à la racine de son domaine, ce que le diagnostic vérifie.

### Plusieurs boutiques <a id="several-shops"></a>

Avec le multiboutique de PrestaShop activé, choisissez en haut du back-office ce que vous réglez : toutes les boutiques, un groupe ou une boutique. Sur un groupe ou une boutique, chaque réglage a une case **Valeur propre à ce niveau**.

| Case | Ce que la boutique ou le groupe utilise |
|---|---|
| Cochée | La valeur que vous lui donnez sur cette page |
| Vide | La valeur du niveau au-dessus : son groupe, puis toutes les boutiques |

Chaque case vaut pour son réglage : les autres continuent de suivre le niveau au-dessus. Videz une case puis **Enregistrer** pour rendre un réglage.

## Qui peut se connecter <a id="access"></a>

![Paramètres de la boutique > Serveur MCP > Assistants connectés > Réglages](images/fr/04-access.png)

| Réglage | Chemin | Que faire |
|---|---|---|
| Employés autorisés ① | **Assistants connectés > Réglages > Employés autorisés à connecter un assistant** | Laissez **Tous les employés**, ou choisissez un profil. Les connexions des employés écartés prennent fin |
| Page de consentement ② | **Assistants connectés > Réglages > Page de consentement** | **Oui** seulement le temps de connecter un assistant, puis **Non** |
| Adresses de retour ③ | **Assistants connectés > Réglages > N'autoriser que ces adresses de retour** | Ajoutez ici un n8n auto-hébergé, puis **Entrée**. Un hôte retiré met fin aux connexions qui l'utilisent |
| Enregistrer ④ | **Assistants connectés > Réglages > Enregistrer** | |

Laissez les autres réglages tels qu'ils sont.

## Outils et prompts <a id="tools"></a>

La page montre une carte pour chaque module qui publie des outils, puis pour chacun qui publie des prompts. **Gérer les outils** (ou **Gérer les prompts**) sur une carte ouvre la liste de ce module dans une fenêtre, avec sa recherche et son propre bouton **Enregistrer**.

![Paramètres de la boutique > Serveur MCP > Outils et prompts](images/fr/05-tools.png)

| Élément | Chemin | Ce qu'il fait |
|---|---|---|
| Groupe ① | **Outils et prompts > Outils disponibles > Gérer les outils > Commandes - lecture** | Les groupes s'ouvrent repliés : cliquez sur un nom en gras pour voir ses outils. Les interrupteurs du groupe retiennent tous les outils qu'il contient |
| Assistants connectés ② | **Outils et prompts > Outils disponibles > Gérer les outils > Assistants connectés** | Activé ou non pour Claude, ChatGPT... |
| Assistant intégré ③ | **Outils et prompts > Outils disponibles > Gérer les outils > Assistant intégré** | Activé ou non pour le chat du back-office |

Chaque carte montre le logo du module, son nom et le nombre d'outils ou de prompts qu'il publie.

| Sur une carte | Ce qu'il fait |
|---|---|
| **Gérer les outils** / **Gérer les prompts** | Ouvre les outils (ou les prompts) de ce module dans une fenêtre : cherchez-les, activez-les, puis **Enregistrer** dans la fenêtre |
| L'interrupteur | Pour un autre module seulement : retient d'un coup tous ses outils (ou ses prompts), pour les assistants connectés et l'assistant intégré. Réactivé, chacun suit de nouveau ses propres interrupteurs. Puis **Enregistrer** |

Les outils des autres modules portent le nom du module devant le leur. Ceux qui ne demandent aucune permission à eux sont dans **Outils des modules - lecture** et **Outils des modules - modifications**, activés et désactivés comme n'importe quel groupe.

Les outils et les prompts d'un autre module ne sont proposés qu'une fois que vous l'avez cherché : cliquez sur **Trouver les modules compatibles** dans **Outils et prompts > Réglages**. Ce bouton trouve les modules qui utilisent les hooks d'O'So MCP Server et ceux qui déclarent leurs outils pour le serveur MCP de PrestaShop, avec des attributs PHP. La ligne à côté du bouton nomme les modules trouvés et la date de la recherche. Cherchez de nouveau après avoir installé ou mis à jour un tel module : **Configuration > Lancer le diagnostic** nomme tout module en attente d'une recherche, avec un lien vers le bouton. Un module qui ne tourne pas sur votre version de PrestaShop est écarté, et la ligne à côté du bouton le nomme.

### Mode compact <a id="compact"></a>

![Outils et prompts > Réglages > Liste compacte des outils](images/fr/06-compact.png)

| Élément | Chemin | Ce qu'il fait |
|---|---|---|
| Liste compacte des outils | **Outils et prompts > Réglages > Liste compacte des outils** | **Oui** : les assistants connectés reçoivent sept outils et cherchent les autres quand ils en ont besoin. **Non** : ils reçoivent la liste entière |

L'un des sept change plusieurs choses à la fois : trente prix à changer, c'est une seule question de votre assistant, pas trente. Chaque élément reste un changement à part dans l'[historique](#history).

Après un changement, actualisez les outils de la connexion dans les réglages de ChatGPT. L'assistant intégré n'est pas concerné.

## Fichiers <a id="files"></a>

| Sens | Ce qui se passe |
|---|---|
| Vers la boutique | L'assistant envoie le fichier lui-même : une photo jointe dans ChatGPT, un fichier qu'il a créé, ou une adresse web. Quand il ne peut pas, il vous donne une page de votre back-office où déposer le fichier |
| Depuis la boutique | Une facture, une photo de produit ou un fichier arrive joint à la réponse de l'assistant : il le lit ou vous le montre. Aucun lien à cliquer |

> [!TIP]
> Un assistant qui exécute du code peut être empêché de joindre votre boutique. Autorisez le domaine de votre boutique dans ses réglages de réseau ou de domaines autorisés : il envoie alors les fichiers sans vous le demander.

## Journal de sécurité <a id="log"></a>

| Réglage | Chemin | Ce qu'il fait |
|---|---|---|
| Tenir un journal de sécurité | **Journal de sécurité > Réglages > Tenir un journal de sécurité** | Connexions, accords et refus, gardés trente jours. **Oui** par défaut |
| Écrire aussi dans les logs de PrestaShop | **Journal de sécurité > Réglages > Écrire aussi dans les journaux de PrestaShop** | Chaque événement aussi dans **Paramètres avancés > Logs**, sans son détail ni adresse IP. **Non** par défaut : PrestaShop ne vide jamais ces logs |
| Garder l'historique des changements | **Journal de sécurité > Réglages > Tenir l'historique des modifications** | Ce que chaque outil change est gardé trente jours avec les valeurs remplacées, pour pouvoir l'annuler. **Oui** par défaut. **Non** : rien n'est gardé, rien ne peut être annulé |

> [!WARNING]
> **Vider le journal** vide aussi l'historique des changements, après une confirmation : rien de ce qu'un assistant a changé avant ne peut plus être annulé.

### Historique des changements <a id="history"></a>

Chaque changement fait par un assistant est une ligne du journal, avec un œil au bout.

![Paramètres de la boutique > Serveur MCP > Journal de sécurité](images/fr/20-log.png)

1. Cliquez sur l'**œil** d'une ligne.
2. Lisez ce qui a changé : l'objet, le champ, sa valeur **Avant** et **Après**.
3. Cliquez sur **Annuler** pour revenir sur l'appel, avec tous les changements qu'il a faits.

![La fenêtre d'un appel](images/fr/21-call.png)

| Colonne | Ce qu'elle dit |
|---|---|
| Objet | Ce qui a été changé : un produit, un fournisseur, un réglage |
| Action | **Ajouté**, **Modifié** ou **Supprimé** |
| Champ, Avant, Après | La valeur remplacée et la nouvelle |
| État | **En place**, **Annulé** avec sa date, ou la raison pour laquelle il ne peut pas être annulé |

| Bouton | Ce qu'il fait |
|---|---|
| Annuler | Revient sur l'appel : tous les changements qu'il a faits, d'un coup |
| Refaire | Affiché une fois l'appel annulé : remet ses changements en place |

Tout ce qu'un outil change peut être annulé : un réglage, une commande avec ses lignes et son stock, une catégorie supprimée, un logo ou une image, les fichiers d'un module remplacés par une nouvelle version.

Certaines lignes disent **Reste** : un e-mail parti, une ligne du journal. Annuler l'appel revient sur tout le reste et les laisse.

![Un appel qui a envoyé un e-mail : le message est annulé, l'e-mail reste](images/fr/22-call-stays.png)

Un fichier est montré par son chemin et sa taille : un logo, une image, `robots.txt`.

Ce qu'une annulation laisse, et que faire alors :

| Ce qui reste | Que faire |
|---|---|
| Une valeur changée de nouveau depuis : la valeur la plus récente est gardée | Annulez d'abord le changement suivant, ou saisissez la valeur vous-même |
| Un e-mail envoyé : la ligne dit **Reste** | Envoyez un correctif au client |
| Un client supprimé : les mots de passe ne sont jamais gardés | Désactivez un compte au lieu de le supprimer : cela s'annule. Un client supprimé s'inscrit de nouveau |
| Un employé ou une clé de webservice supprimés | Recréez-les, avec un nouveau mot de passe ou une nouvelle clé |
| Un fichier de plus de 64 Mo, ou un appel qui touche plus de 256 Mo ou 5 000 fichiers : la ligne donne la taille | Remettez-le depuis la sauvegarde de votre boutique |
| Ce qu'un appel a changé au-delà de ses 1 000 premiers changements : une dernière ligne dit que ce n'a pas été gardé | **Annuler** revient sur les 1 000 gardés. Remettez le reste à la main ou depuis la sauvegarde de votre boutique |
| Un changement écrit en masse : la ligne montre l'instruction, pas les valeurs | Saisissez les valeurs vous-même, ou remettez-les depuis la sauvegarde de votre boutique |
| Un paiement fait chez le prestataire de paiement | Remboursez-le là-bas |

> [!NOTE]
> Les mots de passe et les clés ne sont jamais gardés dans l'historique. Quand un client est supprimé, ce que l'historique gardait de lui part aussi.

Vous pouvez aussi demander à votre assistant : *« Qu'as-tu changé aujourd'hui ? »*, *« Annule le dernier changement de prix. »*

## Droits des employés <a id="rights"></a>

Un assistant reçoit les droits de l'employé qui l'a connecté. Rien de plus.

![Équipe > Permissions](images/fr/access-permissions.png)

**Équipe > Permissions** > le profil ① > cochez ce qu'il peut faire ②.

## Connecter un assistant <a id="connect"></a>

> [!NOTE]
> D'abord : **Paramètres de la boutique > Serveur MCP > Assistants connectés > Réglages > Page de consentement > Oui > Enregistrer**. Tant qu'elle est fermée, l'assistant reçoit une « page introuvable ».

### Étape 1 - Ajouter l'adresse à votre assistant

Collez l'adresse de **Configuration > Adresse à donner à votre assistant**. Où la coller, dans la documentation de chaque assistant :

| Assistant | Type | Documentation |
|---|---|---|
| Claude (web, ordinateur, mobile) | Chat | [Custom connectors](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp) |
| ChatGPT | Chat | [Developer mode and MCP apps](https://help.openai.com/en/articles/12584461) |
| Mistral | Chat | [Configuring a custom connector](https://help.mistral.ai/en/articles/393572-configuring-a-custom-connector) |
| Dust | Chat d'équipe | [Adding an MCP server](https://docs.dust.tt/docs/remote-mcp-server) |
| Claude Code | Ligne de commande | [Connect Claude Code to tools via MCP](https://code.claude.com/docs/en/mcp) |
| Codex (OpenAI) | Ligne de commande | [Model Context Protocol](https://developers.openai.com/codex/mcp) |
| Gemini CLI (Google) | Ligne de commande | [MCP servers with Gemini CLI](https://geminicli.com/docs/tools/mcp-server/) |
| GitHub Copilot CLI | Ligne de commande | [Adding MCP servers](https://docs.github.com/en/copilot/how-tos/copilot-cli/customize-copilot/add-mcp-servers) |
| Cursor | Éditeur de code | [Model Context Protocol](https://cursor.com/docs/context/mcp) |
| VS Code (GitHub Copilot) | Éditeur de code | [Add MCP servers in VS Code](https://code.visualstudio.com/docs/copilot/customization/mcp-servers) |
| Windsurf (Devin Desktop) | Éditeur de code | [MCP servers](https://docs.devin.ai/desktop/devin-local/customizations#mcp-servers) |
| Zed | Éditeur de code | [Model Context Protocol](https://zed.dev/docs/ai/mcp) |
| n8n Cloud | Automatisation | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| n8n auto-hébergé | Automatisation | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| Make | Automatisation | [MCP Client](https://apps.make.com/c5ZhYquO55e90hoCJ0rzt) |

### Étape 2 - Se connecter

![La page de connexion](images/fr/08-signin.png)

Vérifiez d'abord **Les réponses seront envoyées à** : ce doit être votre assistant (`claude.ai`, `chatgpt.com`...).

E-mail ①, mot de passe ②, **Je ne suis pas un robot** ③, **Se connecter** ④.

> [!TIP]
> 5 échecs depuis une même adresse, ou 10 sur un même compte : blocage de 15 minutes.

### Étape 3 - Saisir le code

![L'e-mail](images/fr/10-mail-code.png)

![La page du code](images/fr/09-code.png)

Le code de l'e-mail ①, **Valider** ②. Pas d'e-mail : regardez les indésirables, puis **Renvoyer un code** ③ (après 30 s, puis 45 s, 3 codes au plus).

> [!NOTE]
> Sur une boutique de test, **Assistants connectés > Réglages > Code par e-mail sur la page de consentement > Non** saute cette étape : aucun code n'est demandé. Laissez **Oui** sur une boutique ouverte aux clients : désactivé, un mot de passe volé suffit à connecter un assistant.

### Étape 4 - Autoriser

![La page de consentement](images/fr/11-consent.png)

Vérifiez l'adresse ①, lisez les permissions ②, **Autoriser la connexion** ③.

Un e-mail confirme la connexion :

![L'e-mail envoyé à chaque connexion](images/fr/12-mail-new.png)

### Étape 5 - Refermer la page

**Paramètres de la boutique > Serveur MCP > Assistants connectés > Réglages > Page de consentement > Non > Enregistrer**. L'assistant continue de fonctionner.

## Fournisseurs d'IA <a id="providers"></a>

Les entreprises dont vous utilisez l'IA, ou l'IA de votre propre ordinateur. Chacune est ajoutée une seule fois : l'assistant intégré, le chatbot et la mémoire choisissent ensuite parmi elles, chacun sur sa page, sans dépendre les uns des autres.

![Paramètres de la boutique > Serveur MCP > Fournisseurs d'IA](images/fr/28-providers.png)

| Élément | Chemin | Que faire |
|---|---|---|
| Ajouter un fournisseur ① | **Fournisseurs IA > Ajouter un fournisseur IA** | Choisissez l'entreprise, collez votre clé d'API, **Enregistrer** : la clé est testée aussitôt |
| Utiliser votre ordinateur ② | **Fournisseurs IA > Utiliser l'IA de votre ordinateur** | Suivez les étapes à l'écran, avec O'So AI Relay |
| Nom | **Fournisseurs IA > Modifier > Nom** | Facultatif. Utile avec deux clés de la même entreprise |
| Tester | La flèche à côté de **Modifier > Tester la clé** | Interroge de nouveau le fournisseur, et lit ses modèles |
| Retirer | La flèche à côté de **Modifier > Retirer** | Refusé tant que quelque chose l'utilise : choisissez-en un autre à cet endroit d'abord |

Ce que dit la colonne **Clé** :

| Marque | Ce qu'elle veut dire |
|---|---|
| **Fonctionne** | Le fournisseur a accepté la clé la dernière fois qu'il a été interrogé |
| **Clé refusée** | Il l'a refusée : rien ne répond avec ce fournisseur tant que vous n'avez pas saisi une autre clé |
| **Pas encore testée** | Il n'a jamais répondu : testez-la de nouveau |
| **En ligne** / **Hors ligne** | Votre ordinateur : si O'So AI Relay y tourne ou non |

Où obtenir une clé d'API :

| Fournisseur | Clé d'API |
|---|---|
| Claude (Anthropic) | [console.anthropic.com/settings/keys](https://console.anthropic.com/settings/keys) |
| ChatGPT (OpenAI) | [platform.openai.com/api-keys](https://platform.openai.com/api-keys) |
| Gemini (Google) | [aistudio.google.com/apikey](https://aistudio.google.com/apikey) |
| Mistral | [console.mistral.ai/api-keys](https://console.mistral.ai/api-keys) |
| DeepSeek | [platform.deepseek.com/api_keys](https://platform.deepseek.com/api_keys) |
| Grok (xAI) | [console.x.ai](https://console.x.ai) |
| Cohere | [dashboard.cohere.com/api-keys](https://dashboard.cohere.com/api-keys) |
| Ollama, LM Studio (sur votre ordinateur) | Pas de clé : **Utiliser l'IA de votre ordinateur**, avec [O'So AI Relay](https://github.com/novalo-dev/Somcp-Relay) |

## Assistant intégré <a id="builtin"></a>

Un chat en haut à droite de chaque page du back-office.

![L'assistant intégré](images/fr/chat.png)

**Assistant** ①, choisissez la boutique ②, saisissez votre question et envoyez ③.

Un prompt, choisi parmi les suggestions ou avec le **+** du champ, lance une tâche habituelle. Quand il a besoin de précisions, une période par exemple, ses champs s'ouvrent au-dessus de votre message : remplissez-les, puis envoyez. Ceux marqués facultatifs peuvent rester vides.

Une ligne sous un message dit quand quelque chose s'est mal passé :

| Ligne | Que faire |
|---|---|
| **Non envoyé.** | **Réessayer** envoie de nouveau le message et ses fichiers, **Modifier** les remet dans le champ |
| **Pas de réponse.** | **Réessayer** redemande la réponse. Votre message n'est pas envoyé deux fois |

Vous pouvez parler au lieu d'écrire : cliquez sur le micro à côté du bouton d'envoi, parlez, cliquez de nouveau pour arrêter. Ce que vous dites s'écrit dans le champ, et vous l'envoyez vous-même. Le micro s'affiche là où votre navigateur le permet (Chrome, Edge, Safari, pas Firefox) ; le module n'enregistre rien.

Un super administrateur peut demander à l'assistant de lire les réglages du module, ceux de la page **Chatbot** compris, et de les changer, chaque changement après son accord.

![Paramètres de la boutique > Serveur MCP > Assistant intégré](images/fr/16-builtin.png)

| Élément | Chemin | Que faire |
|---|---|---|
| Ajouter un assistant ① | **Assistant intégré > Vos assistants > Ajouter un assistant** | Choisissez l'un de vos [fournisseurs d'IA](#providers) et son modèle |
| Employés autorisés ② | **Assistant intégré > Réglages > Employés autorisés à utiliser l'assistant intégré** | Laissez, ou choisissez un profil |
| Plafond mensuel ③ | **Assistant intégré > Réglages > Plafond mensuel, tous assistants** | Jetons par mois, 0 = pas de plafond |

### Tâches planifiées <a id="tasks"></a>

L'assistant intégré lance ses tâches planifiées quand l'hébergeur de votre boutique appelle une adresse. Une seule adresse pour la boutique, quel que soit le nombre de tâches. Avec plusieurs boutiques, chacune a la sienne : choisissez la boutique en haut du back-office avant de la copier.

| Élément | Chemin | Que faire |
|---|---|---|
| Adresse à appeler | **Assistant intégré > Tâches planifiées > Adresse à appeler** | **Copier**, donnez-la à votre hébergeur ou à un service de cron |
| Ligne pour une crontab | **Assistant intégré > Tâches planifiées > Ligne pour une crontab** | **Copier**, collez-la dans la crontab de votre serveur |
| Appeler toutes les | **Assistant intégré > Tâches planifiées > Appeler toutes les** | 5, 10, 15, 30 ou 60 minutes, comme réglé chez votre hébergeur, puis **Enregistrer** |
| Dernier appel | **Assistant intégré > Tâches planifiées > Dernier appel** | Vérifiez que l'hébergeur appelle : **Jamais** tant qu'il ne l'a pas fait |
| Nouvelle adresse | **Assistant intégré > Tâches planifiées > Régénérer l'adresse** | L'ancienne adresse s'arrête aussitôt : donnez la nouvelle à votre hébergeur |

Chaque tâche tourne dans une conversation de l'employé à qui elle appartient, avec ses seuls droits. Une tâche qui demande avant un changement attend son accord dans cette conversation ; une tâche qui agit seule fait le changement.

> [!NOTE]
> Une tâche est active et l'hébergeur n'a pas appelé depuis plus de trois fois son rythme : le bloc et le diagnostic vous préviennent. Vérifiez la ligne de la crontab, ou le service de cron, chez votre hébergeur.

Dans le chat, demandez la liste de vos tâches planifiées : vous voyez les vôtres, un super administrateur voit toutes les tâches de la boutique. Demandez à l'assistant de créer, changer, mettre en pause, reprendre ou supprimer une tâche : chaque changement attend votre accord sur une carte, avec **Manuel** ou **Auto** au choix. Une nouvelle tâche est **Manuel** sauf si vous choisissez **Auto** sur sa carte. L'heure est la vôtre, telle que votre ordinateur la lit : une tâche réglée sur un autre fuseau le nomme à côté de son heure, par exemple **(Asia/Tokyo)**.

**Tâches planifiées**, sous **Nouvelle conversation** dans le menu du chat, ouvre la liste de vos tâches sans ouvrir de conversation :

| Élément | Que faire |
|---|---|
| **Mettre en pause** / **Reprendre** | Arrête une tâche, ou la relance à sa prochaine heure |
| **Modifier** | Ouvre une nouvelle conversation avec la demande commencée : complétez-la et envoyez |
| **Supprimer** | Confirmez, et la tâche disparaît |
| **Nouvelle tâche** | À côté du titre de la liste : une nouvelle conversation avec la demande commencée |

## Chatbot <a id="chatbot"></a>

Un chat sur votre boutique qui répond à vos clients. Il a son propre fournisseur, son propre modèle et ses propres limites : l'assistant intégré de vos employés n'y change rien.

![Le chat sur la boutique](images/fr/25-chatbot-shop.png)

### Étape 1 - L'activer

![Paramètres de la boutique > Serveur MCP > Chatbot](images/fr/23-chatbot.png)

| Élément | Chemin | Que faire |
|---|---|---|
| L'activer ① | **Chatbot > Chatbot sur la boutique** | **Oui**, puis **Enregistrer** |
| Fournisseur et modèle ② | **Chatbot > Fournisseur et modèle** | Choisissez l'un de vos [fournisseurs d'IA](#providers), puis son modèle. **Automatique** en prend un du milieu de la gamme. Sans fournisseur, ou quand il a refusé votre clé, le chat n'est pas sur votre boutique et la page dit pourquoi |
| Consignes | **Chatbot > Consignes > Modifier** | Un bloc par sujet, voir ci-dessous |

#### Ses consignes <a id="chatbot-instructions"></a>

![Paramètres de la boutique > Serveur MCP > Chatbot > Consignes > Modifier](images/fr/26-chatbot-instructions.png)

| Bloc | Quoi écrire |
|---|---|
| **Identité** | Qui il est : son rôle, votre métier, s'il parle de lui au masculin ou au féminin. Il ne se fait jamais passer pour une personne |
| **Ton** | Comment il parle |
| **À savoir** | Ce que vos pages et vos produits ne disent pas |
| **À ne pas faire** | Ce qu'il laisse à votre équipe ou ne dit jamais |
| **Mots à éviter** ① | Des mots ou des expressions, un par ligne ou entre virgules. Écrivez chaque forme : *désolé, je m'excuse* |

Le module cherche les mots à éviter dans chaque réponse, avant que votre client la voie :

| Réglage | Ce qu'il fait |
|---|---|
| **Reformuler la réponse** | **Oui** par défaut : une réponse qui contient l'un de ces mots est réécrite sans lui. **Non** : elle est affichée telle quelle |
| **Reformulée par** ② | Le fournisseur et le modèle qui la réécrivent. **Le fournisseur du chatbot** tant que vous n'avez pas choisi. Un petit modèle suffit et coûte moins |

Une réponse est réécrite une fois au plus. Quand la nouvelle est beaucoup plus longue, ou change un prix ou un lien, la première est gardée. Si un mot de la liste est toujours là, le module retire sa phrase, ou le mot seul à côté d'un prix ou d'un lien : votre client ne le lit jamais. *désolé* vaut aussi pour *désolée*, *désolés* et *désolées*.

### Étape 2 - Choisir ce qu'il peut faire

| Élément, dans **Chatbot > Ce qu'il peut faire** ③ | Sur **Oui** |
|---|---|
| **Pages de la boutique et coordonnées** | Il répond à partir de vos propres pages, de vos coordonnées, des horaires de vos magasins et de vos transporteurs, avec leurs délais et leurs prix. Un magasin s'affiche comme une carte avec un bouton pour l'appeler |
| **Chercher dans le catalogue et montrer des produits** | Il trouve vos produits et les montre en cartes, avec les boutons que vous choisissez plus bas. Il connaît leurs déclinaisons, vos packs, vos réductions, et les codes de réduction que vous affichez dans le panier |
| **Lire le panier et le modifier quand le client le demande** | Il dit ce que contient le panier, ajoute, change ou retire un produit. Il ne peut ni payer ni commander |
| **Lire les commandes d'un client connecté** | Un client connecté demande où en est sa commande. Désactivé tant que vous ne l'activez pas : ce qu'il lit est envoyé au fournisseur que vous avez choisi |

Le chatbot connaît la page d'où votre client écrit. Sur la page d'un produit, il peut demander *celui-ci est-il en stock ?* sans le nommer. Un produit ou une commande qu'il n'a pas le droit de voir ne lui est jamais nommé.

**Chatbot > Boutons d'une fiche produit** : cochez les boutons que vous voulez, mettez-les dans votre ordre avec les flèches, puis **Enregistrer**. Tant que vous n'avez pas choisi, une carte a **Commander** et **Ajouter au panier**.

| Bouton | Ce qu'il fait |
|---|---|
| **Commander** | Met le produit dans le panier et va à la commande |
| **Ajouter au panier** | Met le produit dans le panier, le client reste sur la page |
| **Voir le produit** | Ouvre la page du produit |
| **Poser une question** | Interroge le chatbot sur ce produit |
| **Me prévenir du retour** | Ouvre la page d'un produit en rupture, où le client laisse son e-mail. Demande le module **Alertes par e-mail** |

Aucun coché : une carte ouvre seulement le produit. Un bouton qui ne ferait rien pour un produit est retiré de sa carte. Un autre module peut donner à un produit son propre bouton, ses textes ou son formulaire, comme **Demander un devis**.

**Chatbot > Choisir la déclinaison sur la fiche** : sur **Oui**, un produit en plusieurs tailles, couleurs ou autres déclinaisons se choisit sur sa carte. Rien n'est choisi à la place du client ; une fois qu'il a choisi, le prix, l'image et les boutons sont ceux de sa déclinaison. Sur **Non**, ou au-delà de 20 déclinaisons, la carte ouvre la page du produit.

Un produit avec des champs de **Personnalisation** les demande sur sa carte quand le client le commande : son texte, ou son image. Il peut aussi dire le texte dans la conversation. Avec plus de 6 champs, cela se remplit sur sa page.

![Un produit dans le chat : la déclinaison choisie, puis un texte à imprimer](images/fr/31-chatbot-card.png)

### Étape 3 - Lui donner votre apparence

![Paramètres de la boutique > Serveur MCP > Chatbot > Apparence](images/fr/24-chatbot-look.png)

**Chatbot > Apparence** montre trois modèles : **Appliquer** en met un sur votre boutique, **Modifier** ouvre ses réglages avec le chat à côté. Un nouveau chatbot commence en **Pastille**.

| Élément | Chemin | Que faire |
|---|---|---|
| Apparence d'un modèle | **Chatbot > Apparence > Modifier** | Sa couleur, son côté de l'écran et les mots de son bouton |
| Place du bouton | **Chatbot > Apparence > Modifier > Remonter de**, **Écarter du bord de** | Des pixels à ajouter quand un autre bouton de votre boutique le recouvre encore |
| Nom | **Chatbot > Apparence > Nom** | Le nom que vos clients voient en haut de la bulle |
| Ligne sous le nom | **Chatbot > Apparence > Ligne sous le nom** | Les mots sous son nom, dans chaque langue : **Assistant automatique** tant que vous ne les changez pas |
| Icône | **Chatbot > Apparence > Icône** | Choisissez un dessin ou le logo de l'assistant qui répond, ou **Parcourir** pour votre propre image : JPEG, PNG, GIF ou WebP, 512 Ko au plus. La vôtre passe en premier tant que vous la gardez |
| Ligne du bas | **Chatbot > Apparence > Ligne en bas du chat** | La phrase sous le champ où vos clients écrivent. Elle doit toujours dire que les réponses sont automatiques |

Le chat à côté des champs montre aussitôt ce que vous saisissez. Chaque texte a la liste de vos langues à côté de lui. Vidé, il reprend les mots du module.

### Étape 4 - Accueillir vos clients sur chaque page

![Paramètres de la boutique > Serveur MCP > Chatbot > Accueil et questions](images/fr/29-chatbot-welcome.png)

Un client qui ouvre le chat sur un produit n'a pas les mêmes questions que celui qui regarde son panier. Chaque page a son titre, sa phrase et jusqu'à quatre questions, déjà écrits dans les langues du module.

1. **Chatbot > Accueil et questions > Page de la boutique** ① : choisissez une page.
2. Changez ses textes. Cliquez sur un bouton de **Mots qui changent tout seuls** ② pour écrire un nom qui suit la page.
3. Regardez le chat à droite, puis **Enregistrer**.

| Page de la boutique | Où elle s'affiche |
|---|---|
| **Toutes les pages** | Toute page sans textes à elle, et partout où un champ d'une autre page est vide |
| **Page d'accueil**, **Catégorie**, **Fiche produit**, **Résultats de recherche** | Pendant que le client cherche un produit |
| **Marque**, **Fournisseur**, **Promotions**, **Nouveaux produits**, **Meilleures ventes** | Les autres listes de produits |
| **Panier**, **Commande confirmée**, **Compte client** | Autour de sa commande. Le compte, c'est sa page d'accueil, les commandes, les avoirs, les bons de réduction et le suivi d'une commande sans compte |
| **Page de contenu**, **Page de contact**, **Magasins**, **Page introuvable** | Les autres pages |

| Mot | Ce qui prend sa place | Sur |
|---|---|---|
| `{shop}` | Le nom de votre boutique | Toutes les pages |
| `{product}` | Le nom du produit | Page produit |
| `{category}` | Le nom de la catégorie | Catégorie, page produit |
| `{brand}` | Le nom de la marque | Marque, page produit |
| `{supplier}` | Le nom du fournisseur | Fournisseur |
| `{search}` | Les mots cherchés, 64 caractères au plus | Résultats de recherche |
| `{page}` | Le titre de la page | Page de contenu |

Une question qui nomme ce que la page n'a pas, comme la marque d'un produit qui n'en a pas, n'y est pas affichée.

| Élément | Chemin | Que faire |
|---|---|---|
| Client connecté | **Chatbot > Accueil et questions > Titre pour un client connecté**, **Message d'anniversaire** | Affichés sur chaque page. `{firstname}` vaut pour son prénom |

> [!NOTE]
> Vous aviez écrit votre propre phrase ou vos questions avant que les pages aient les leurs ? Après la mise à jour, elles restent sur toutes les pages : remplissez les pages que vous voulez changer.

### Étape 5 - Régler qui l'a, les limites et les messages

| Élément | Chemin | Que faire |
|---|---|---|
| Clients | **Chatbot > Limites et équipe > Clients > Modifier** | Par groupe de clients : le chat activé ou non, **Plusieurs demandes** activé ou non, et une limite de jetons à lui |
| Limites | **Chatbot > Limites et équipe > Limites** | Jetons par conversation, par client et pour la boutique sur 24 heures, et pour la boutique par mois, 0 = pas de limite. Tant que vous ne les changez pas : 50 000, 100 000, 500 000 et aucune |
| Où vont les messages | **Chatbot > Limites et équipe > Où vont les messages** | Le contact du SAV. Un visiteur donne d'abord une adresse e-mail : quand son domaine n'existe pas, le chatbot lui demande de la vérifier |
| Quand votre équipe répond | **Chatbot > Limites et équipe > Le chatbot répond de nouveau après** | Une fois que votre équipe a répondu, le chatbot se tait et chaque message va à votre équipe, pendant cette durée |
| Politique de confidentialité | **Chatbot > Limites et équipe > Politique de confidentialité** | La page vers laquelle la bulle renvoie, ou **Aucun lien** |

Un client peut parler au lieu d'écrire : le micro à côté du bouton d'envoi écrit ce qu'il dit, jusqu'à ce qu'il clique de nouveau ou ne dise rien pendant une minute, et il l'envoie lui-même. Le micro s'affiche là où son navigateur le permet (Chrome, Edge, Safari, pas Firefox) ; le module n'enregistre rien.

Le chat ne s'affiche jamais pendant la commande, ni là où un client se connecte ou remplit ses informations, ses adresses ou un retour. Ses jetons comptent dans ses propres limites, jamais dans le plafond de la page **Assistant intégré**. Une fois une limite atteinte, il dit à votre client qu'il ne peut plus répondre aujourd'hui et renvoie vers votre page de contact.

### Lire les conversations

**Chatbot > Conversations** liste les 100 plus récentes, avec leurs jetons. L'œil d'une ligne en ouvre une, **Voir le fil de discussion** ouvre son fil dans le SAV : le message y est un résumé, et **Voir la conversation avec le chatbot** montre le tout comme le client l'a vu.

![Une conversation, avec une réponse réécrite](images/fr/27-chatbot-conversation.png)

Une réponse réécrite montre les deux : ce que votre client a lu, et la première réponse. Il ne voit jamais celle-ci.

Une demande sur une commande d'un client connecté est rangée sur cette commande : vous la retrouvez aussi dans les messages de la commande.

| Qui écrit | Ce qu'il retrouve |
|---|---|
| Un client connecté | Sa conversation, sur n'importe quel appareil |
| Un visiteur | Sa conversation, jusqu'à ce qu'il ferme son navigateur. Quand il se connecte, elle le suit dans son compte. Ce que votre équipe répond lui arrive à l'adresse e-mail qu'il a donnée |

#### Une demande ou plusieurs <a id="chatbot-requests"></a>

![Paramètres de la boutique > Serveur MCP > Chatbot > Limites et équipe](images/fr/30-chatbot-customers.png)

**Chatbot > Limites et équipe > Clients > Modifier > Plusieurs demandes** en décide pour chaque groupe de clients ① :

| Sur | Ce qu'a un client du groupe |
|---|---|
| **Non**, tant que vous ne le changez pas | Une conversation. Quand elle atteint **Tokens par conversation**, son message suivant ouvre la suivante tout seul |
| **Oui** | **Nouvelle demande** en commence une autre à côté de celle qu'il a, et **Mes demandes** les liste toutes |

Un client qui en a déjà plusieurs garde **Mes demandes** sur **Non** : il lit toujours ce que votre équipe a répondu.

> [!NOTE]
> Une conversation du chatbot est gardée douze mois après son dernier message, puis supprimée : **Chatbot > Limites et équipe > Conserver les conversations** choisit moins (1, 3 ou 6 mois). Les conversations d'un client sont effacées avec son compte.

## Le serveur MCP de PrestaShop <a id="official"></a>

Avec le module serveur MCP de PrestaShop (`ps_mcp_server`) installé, les outils et les prompts d'O'So MCP Server y sont proposés aussi, sous **O'So MCP Server** : sept outils, qui cherchent et lancent tous les autres, et les prompts.

1. **Paramètres de la boutique > Serveur MCP > Assistants connectés > Réglages > Compte pour le serveur MCP de PrestaShop** : choisissez le compte au nom duquel les outils agissent, puis **Enregistrer**. Tant que vous ne le changez pas, c'est le premier compte de la boutique.
2. Dans ce module, ajoutez les personnes qui peuvent se connecter, sur sa page **Members & permissions**. Elles n'ont pas besoin d'être des employés.
3. Connectez l'assistant à ce module, comme son propre guide l'explique.

> [!WARNING]
> Tous ceux que ce module laisse entrer agissent au nom du compte que vous avez choisi. Choisissez-en un qui n'a que les droits dont ils ont besoin.

| Quoi | Où | Remarque |
|---|---|---|
| Quel compte | **Assistants connectés > Réglages > Compte pour le serveur MCP de PrestaShop** | Les outils reçoivent ses droits, comme dans **Droits des employés**. **Aucun** : tous les outils y sont refusés |
| Tous les outils d'un coup | La ligne d'O'So MCP Server dans ce module | Activé ou non |
| Un outil | **Outils et prompts > Outils disponibles > Assistants connectés** | Désactivé ici, refusé là-bas aussi |
| Un prompt | **Outils et prompts > Prompts disponibles > Assistants connectés** | Désactivé ici, refusé là-bas aussi |
| Lecture seule | Le rôle **Viewer** de ce module | Cherche et lit, ne change rien |
| Fichiers | - | Donnés sous forme d'une adresse valable 15 minutes, jamais joints |

> [!NOTE]
> Installez les deux modules dans n'importe quel ordre : ce module trouve O'So MCP Server dans les deux cas. Si O'So MCP Server manque sur sa page **Modules & features**, relancez la découverte depuis sa page **Developer options**.

## Pour un développeur <a id="developer"></a>

Un autre module peut publier ses propres outils et prompts à travers O'So MCP Server, et compléter le chatbot de la boutique. Il garde sa logique : O'So MCP Server s'occupe du protocole, de la connexion, de la page de consentement, des droits, du journal et de vos interrupteurs.

Il y a deux façons, et un module en utilise une seule : un module abonné aux hooks ci-dessous est lu par ses hooks uniquement. Dans les deux cas, le module ne nomme aucune classe d'O'So MCP Server. Le contrat entier, avec un exemple qui fonctionne pour chaque façon, est dans [Extending somcp from your own module](https://github.com/novalo-dev/Prestashop-MCP-Server/blob/main/docs/EXTENDING.md) (en anglais).

### Avec des attributs PHP <a id="attributes"></a>

Un module qui répond à `isMcpCompliant()` et marque des méthodes publiques de son dossier `src/` avec `#[PsMcpTool]` ou `#[PsMcpPrompt]` n'a rien à ajouter. Ce sont les attributs du serveur MCP de PrestaShop : la même déclaration sert les deux serveurs, à partir de PrestaShop 8.2.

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

L'outil est publié sous le nom du dossier du module, un tiret, puis son propre nom : `mymodule-count_orders_by_status`. Ce que l'attribut ne sait pas dire va dans son `meta` :

| Clé de `meta` | Sur | Ce qu'elle dit |
|---|---|---|
| `mcp/permission` | Outil, prompt | Le droit du back-office que l'outil demande : `['edit', 'AdminOrders']`. Sans elle, un droit sur la page Modules |
| `mcp/scopes` | Outil, prompt | Les permissions affichées sur la page de consentement, du nom vers le libellé |
| `mcp/files` | Outil | `true` quand l'outil prend un fichier |
| `mcp/domain` | Outil, prompt | Le domaine de traduction de ses textes, comme `Modules.Mymodule.Admin` |
| `mcp/tools` | Prompt | Les outils que le prompt utilise |
| `mcp/icon` | Prompt | Son icône |

`readOnlyHint: true` marque un outil qui ne fait que lire, `openWorldHint: true` un outil qui joint un service hors de la boutique.

### Avec des hooks <a id="hooks"></a>

Le module enregistre à l'installation les hooks dont il a besoin, et chaque méthode renvoie un simple tableau. Rien n'est appelé quand O'So MCP Server n'est pas installé, et l'ordre d'installation ne compte pas.

| Hook | Ce que le module renvoie |
|---|---|
| `actionSomcpRegisterTools` | Ses outils, et les permissions qu'ils demandent : `['scopes' => [...], 'tools' => [...]]` |
| `actionSomcpRegisterPrompts` | Ses prompts : `['prompts' => [...]]` |
| `actionSomcpChatbotTools` | Des outils pour le chatbot de la boutique. N'importe quel visiteur peut les lui faire appeler : ne lui donnez que ce qu'un visiteur peut faire sur vos propres pages |
| `actionSomcpChatbotCardButtons` | Les boutons d'un produit dans le chat, pour une réservation, un abonnement ou un devis |
| `actionSomcpChatbotCardBlocks` | Des blocs sur la carte d'un produit : un texte, une liste ou un formulaire, sous forme de données, jamais de balises |
| `actionSomcpChatbotCardSubmit` | Reçoit le formulaire d'un bloc, une fois ses valeurs vérifiées |

Les méthodes des deux premiers hooks doivent être déclarées `: array` et renvoyer le tableau : une méthode qui ne renvoie rien ne publie rien.

### Vérifier votre module <a id="developer-check"></a>

1. Cliquez sur **Trouver les modules compatibles** dans **Outils et prompts > Réglages** : votre module est nommé et a sa carte, et **Gérer les outils** liste ses outils.
2. Lisez le **Journal de sécurité** : aucune ligne `tool_declaration_refused`, `prompt_declaration_refused`, `tool_schema_refused` ou `tool_result_refused` ne nomme votre module.
3. Commencez une nouvelle conversation dans votre assistant : vos outils sont listés, et vos prompts sont dans son menu.

## Dépannage <a id="troubleshooting"></a>

| Problème | Solution |
|---|---|
| L'assistant reçoit « page introuvable » | **Assistants connectés > Réglages > Page de consentement > Oui** |
| « Trop de tentatives » | Attendez 15 minutes |
| Pas de code par e-mail | Dossier des indésirables, puis **Paramètres avancés > E-mail**, puis **Journal de sécurité** (`code_mail_failed`). Sur une boutique de test : **Assistants connectés > Réglages > Code par e-mail sur la page de consentement > Non** |
| La connexion échoue | **Configuration > Lancer le diagnostic** |
| n8n auto-hébergé refusé | **Assistants connectés > Réglages > N'autoriser que ces adresses de retour** : ajoutez son nom d'hôte |
| L'assistant s'est arrêté après 30 jours sans usage | Connectez-le de nouveau |
| O'So MCP Server manque dans le serveur MCP de PrestaShop | **Developer options** de ce module : relancez la découverte |
| Serveur MCP de PrestaShop : « No back office account is chosen » | **Assistants connectés > Réglages > Compte pour le serveur MCP de PrestaShop** : choisissez un compte actif |

![Après trop de tentatives](images/fr/18-blocked.png)

## Mises à jour et assistance <a id="support"></a>

![Paramètres de la boutique > Serveur MCP > Aide et mises à jour](images/fr/17-help.png)

| Élément | Chemin | Que faire |
|---|---|---|
| Vérifier les nouvelles versions ① | **Aide et mises à jour > Mises à jour > Rechercher les nouvelles versions** | **Oui** : le module demande une fois par jour à novalo.fr la dernière version et les listes que ses pages affichent, comme les contributeurs. **Non** : rien n'est demandé |
| Vérifier maintenant ② | **Aide et mises à jour > Mises à jour > Vérifier maintenant** | Quand une version est sortie : **Télécharger le zip**, puis [Installation](#installation) |

### Besoin d'aide ? <a id="help"></a>

À la fin de **Aide et mises à jour**, **Besoin d'aide ?** rassemble les chemins vers une réponse.

| Élément | Ce qu'il fait |
|---|---|
| **Signaler un problème ou une idée** | Ouvre GitHub, où le module se construit en public |
| **Documentation** | La documentation de la version que vous avez installée |
| **Code source** | Le code du module sur GitHub |
| La ligne avec **Copier** | Les versions du module, de PrestaShop et de PHP : collez-la dans votre message |

1. Dites sur quelle page vous étiez et ce que vous avez fait.
2. Dites ce que vous attendiez, et ce qui s'est passé à la place.
3. Donnez le texte exact du message d'erreur, ou une capture d'écran.

Les messages sur GitHub sont publics : ne collez jamais une clé, un mot de passe, l'adresse de votre back-office ni les coordonnées d'un client.

Désinstaller supprime tous les assistants connectés et tous les jetons.
