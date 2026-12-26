# Security policy

This module is an OAuth 2.1 authorization server and an MCP server running
inside a shop. A flaw in it can expose a shop's orders and customers, so please
report vulnerabilities privately.

## How to report

Use GitHub's private vulnerability reporting: open the **Security** tab of this
repository and click **Report a vulnerability**. Only the maintainers see the
report.

Please do **not** open a public issue, pull request or discussion for a
vulnerability before it is fixed.

Include what you can of:

- the affected file or endpoint, and the PrestaShop and PHP versions;
- the steps to reproduce, or a proof of concept;
- what an attacker gains: which data, which account, which shop.

## What happens next

- An acknowledgement within **3 working days**.
- A first assessment within **10 working days**: confirmed or not, and how
  serious.
- A fix released as soon as it is ready, then a public advisory crediting you,
  unless you prefer to stay anonymous.

## In scope

- The OAuth flow: client registration, redirect URI validation, PKCE,
  authorization codes, access and refresh tokens, revocation.
- The authorization page (employee sign-in, e-mailed code and consent) and the
  deposit page,
  and how they identify the employee.
- The MCP endpoint: authentication, scope and back office permission checks,
  the shop boundary on multistore installs, the sealed state used between the
  two halves of a call.
- What the shop's visitors reach: the address the chat bubble calls, what the
  chatbot reads for the customer who writes, what he puts in the cart from a
  card, the text and the picture of a product made for him included, and the
  page that unsubscribes from the marketing e-mails.
- File deposits: type checking, storage, access, the direct address an
  assistant posts a file to, and the files `somcp_download_file` hands over.
- Anything that leaks a token, a code or a secret, including into the logs.
- The contract other modules use (`SomcpContract`) and the reading of their
  `#[PsMcpTool]` and `#[PsMcpPrompt]` declarations (`SomcpPsMcpTools`), where
  either could let a module or a request reach more than it declared.
- What a module brings to the chat of the shop (`SomcpChatbotModules`): its
  tools, its blocks and its forms, where one could put markup or a script in
  the page, or be sent values it did not ask for.
- The tools offered to PrestaShop's own MCP server (`SomcpPsMcpServer`,
  `src/PsMcpServer/`), where a user of that server could act as another
  account than the one chosen in the settings, or beyond that account's
  rights.

## Out of scope

- Vulnerabilities in PrestaShop itself or in another module: report them to
  their maintainers.
- A shop served without HTTPS, or a server configuration that exposes files the
  module does not control.
- What an MCP client or an AI model does with data it was legitimately given.
- Attacks that need back office administrator access to begin with.

## Supported versions

Only the latest release is supported. Fixes go to the main branch and ship in
the next release.
