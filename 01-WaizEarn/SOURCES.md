# Technical references • WaizEarn

Consult the current method signatures and publisher account settings again before activation. These documents explain platform behavior. They do not confirm a particular production account, subscription, entitlement, zone or bot permission.

## Identity

- Verify Google ID tokens on the backend and use the stable subject as the identity key. [Google Identity Services](https://developers.google.com/identity/gsi/web/guides/verify-google-id-token)
- Use registered Telegram Login clients and verify the returned identity. [Telegram Login](https://core.telegram.org/bots/telegram-login)
- Web app data requires server validation with the right bot. [Telegram Mini Apps](https://core.telegram.org/bots/webapps#validating-data-received-via-the-mini-app)

## Advertising and service workers

- Check content eligibility, incentives and traffic rules before enabling an integration, particularly sections 2.3 and 8. [Monetag publisher terms](https://monetag.com/terms/)
- Website verification and a display placement have different roles. Check the exact configured origin and use the assigned publisher tag. [Add and verify a site](https://help.monetag.com/en/articles/6726312-how-do-i-get-started-as-a-publisher-add-and-verify-your-website-s) and [MultiTag formats](https://help.monetag.com/en/articles/6726670-multitag-all-in-one)
- A Direct Link is an ad destination. Its presence is insufficient evidence for a reward. [Monetag Direct Link](https://help.monetag.com/en/articles/6726647-direct-link-smart-link-direct-ads) describes placement. [Postbacks](https://docs.monetag.com/docs/postbacks/) documents the Telegram Mini Apps SDK. Require a documented and approved browser verification method before linking a web incentive.
- Check scope, same-origin requirements and registration replacement before any worker change. [MDN worker registration](https://developer.mozilla.org/en-US/docs/Web/API/ServiceWorkerContainer/register)

## PromotersApp

- Read live actor and bot rights, especially can_be_edited. Use Telegram's exact current writable fields. [getChatMember](https://core.telegram.org/bots/api#getchatmember), [ChatMemberAdministrator](https://core.telegram.org/bots/api#chatmemberadministrator) and [promoteChatMember](https://core.telegram.org/bots/api#promotechatmember).
- Browser reporting of Brave may be absent or unreliable. [Brave’s website detection notes](https://github.com/brave/brave-browser/wiki/Detecting-Brave-%28for-Websites%29) explain the browser API and its limits.
