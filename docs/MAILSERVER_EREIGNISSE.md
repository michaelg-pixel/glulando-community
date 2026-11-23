# Ereignisse vom eigenen Mailserver (Ersatz für den Mailjet-Webhook)

Mailjet hat harte Bounces, Beschwerden und Abmeldungen selbst gemeldet. Ein eigener Server (Hetzner) bekommt sie als
Fehlermail (DSN) in das Postfach der Rückläufer-Adresse. Damit die Sperrliste und die Aufwärm-Bremse weiter arbeiten,
meldet ein kleines Skript auf dem Mailserver jedes Ereignis an Glulando.

## Einrichtung (einmalig)

1. In der `.env` von Glulando: `MAILSERVER_WEBHOOK_SECRET=<langes Zufallswort>` (nie in den Chat oder ins Repo).
2. Auf dem Mailserver: Rückläufer-Adresse (`bounces@michael-gluska.de`) als Postfix-Pipe an das Skript leiten.

## Schnittstelle

```
POST https://community.glulando.de/api/v1/webhooks/mailserver?secret=<MAILSERVER_WEBHOOK_SECRET>
Content-Type: application/json

{"events":[{"type":"hard_bounce","email":"a@example.de","detail":"550 5.1.1 user unknown"}]}
```

`type` ist einer von: `hard_bounce` (sperrt), `soft_bounce` (sperrt nie), `blocked`, `complaint`, `unsub`.
Ohne `MAILSERVER_WEBHOOK_SECRET` oder mit falschem Wort nimmt die Route nichts an (Antwort 200 `ignored`).

## Beispiel für das Skript auf dem Mailserver (Fehlermail von stdin)

```bash
#!/bin/sh
# Liest eine Fehlermail, holt Empfänger und Status, meldet "hard_bounce" bei 5.x.x, sonst "soft_bounce".
MAIL=$(cat)
RCPT=$(printf '%s' "$MAIL" | grep -i -m1 '^Final-Recipient:' | sed 's/.*;[ ]*//' | tr -d '<> \r')
STATUS=$(printf '%s' "$MAIL" | grep -i -m1 '^Status:' | sed 's/^Status:[ ]*//' | tr -d '\r')
[ -z "$RCPT" ] && exit 0
case "$STATUS" in 5.*) TYPE=hard_bounce ;; *) TYPE=soft_bounce ;; esac
curl -s -m 10 -X POST -H 'Content-Type: application/json' \
  -d "{\"events\":[{\"type\":\"$TYPE\",\"email\":\"$RCPT\",\"detail\":\"$STATUS\"}]}" \
  "https://community.glulando.de/api/v1/webhooks/mailserver?secret=$MAILSERVER_WEBHOOK_SECRET"
```

Beschwerden (Spam-Meldungen) kommen nur von Anbietern, die Feedback-Schleifen (FBL) bieten; sie lassen sich später mit
`"type":"complaint"` einspeisen. Abmeldungen laufen bereits über den eigenen Abmelde-Link der Mails.

## Was sich beim Umstieg ändert

- Mailjet-Öffnungen (`open`) für die Lead-Mail-Kampagnen (`wlc_recipients.opens`) entfallen: Nachfass-Schritte mit
  „nicht geöffnet“ gelten dann für alle als nicht geöffnet. Der Autoresponder zählt Öffnungen und Klicks über den eigenen Pixel.
- Kein Kontakt-Sync mehr zu Mailjet-Listen (Affiliate, Warteliste, Digistore); die Kontakte bleiben in Glulando.
