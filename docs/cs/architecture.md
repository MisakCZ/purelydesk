# Architektura a tok ticketu

PurelyDesk je konvenční Laravel aplikace se serverově renderovanými Blade šablonami. Používá LDAP kompatibilní autentizaci, lokální databázi pro aplikační data, chráněné úložiště příloh a volitelné e-mailové integrace.

## Vysoká úroveň architektury

Prohlížeč komunikuje s Laravel aplikací přes HTTPS. Laravel renderuje Blade view, kontroluje oprávnění přes policy, ukládá aplikační data do MariaDB/MySQL, ověřuje uživatele proti LDAP kompatibilnímu adresáři, ukládá přílohy mimo public webroot a odesílá odchozí e-maily přes Laravel mail konfiguraci.

Laravel scheduler řeší opakované příkazy, například automatické uzavření vyřešených ticketů a volitelný experimentální polling příchozího Maildiru.

```mermaid
flowchart LR
    Browser[Prohlížeč] --> Laravel[Laravel aplikace]
    Laravel --> DB[(MariaDB / MySQL)]
    Laravel --> LDAP[LDAP kompatibilní adresář]
    Laravel --> Storage[Neveřejné úložiště příloh]
    Laravel --> Mail[Mail server / SMTP relay]
    Scheduler[Laravel scheduler] --> Laravel
    Maildir[Lokální Maildir - experimentální inbound] --> Laravel
```

## Hlavní části aplikace

- Autentizace: primární přihlášení je přes LDAP. Lokální demo login je dostupný pouze v prostředí local/testing.
- Tickety: záznamy ticketů, stav, priorita, kategorie, viditelnost, zadavatel, řešitel, sledující a historie.
- Komentáře a interní poznámky: veřejná konverzace viditelná zadavateli je oddělená od interních poznámek pro pracovníky helpdesku.
- Přílohy: metadata jsou v databázi, soubory jsou v neveřejném úložišti.
- Notifikace: odchozí e-mailové notifikace se vybírají podle typu události a filtrují přes oprávnění. Webové UI zároveň sleduje nepřečtené aktivity ticketů pro kontext zadavatele, řešitele a sledujících.
- Scheduler: opakované workflow příkazy, například automatické uzavření resolved ticketů a volitelný inbound polling.
- Dokumentace a konfigurace: veřejná dokumentace používá bezpečné placeholdery; tajné hodnoty konkrétní instalace patří do `.env`.

## Životní cyklus ticketu

Diagram ukazuje konceptuální tok ticketu. Konkrétní stavy jsou zakládány seedery a instalace je může upravit, ale obecný životní cyklus zůstává stejný.

```mermaid
stateDiagram-v2
    [*] --> New
    New --> InProgress: přiřazeno nebo zahájeno
    InProgress --> Resolved: řešitel označí vyřešeno
    Resolved --> Closed: zadavatel potvrdí
    Resolved --> Closed: automatické uzavření
    Resolved --> InProgress: problém trvá a ticket má řešitele
    Resolved --> New: problém trvá bez řešitele
    Closed --> [*]
```

Typický tok:

- zadavatel založí ticket;
- řešitel nebo admin ticket vytřídí;
- ticket přejde z nového nebo aktivně řešeného stavu do vyřešeno;
- zadavatel může potvrdit vyřešení nebo oznámit, že problém trvá;
- vyřešené tickety se mohou po nastavené lhůtě automaticky uzavřít.

## Role a viditelnost

PurelyDesk používá tři hlavní role:

- user/zadavatel: zakládá a sleduje vlastní tickety;
- solver/řešitel: řeší přiřazené nebo viditelné provozní tickety;
- admin: má plný administrativní přístup.

Admin přístup automaticky neznamená, že se uživatel chová jako řešitel pro dashboard a notifikace. Pokud má admin zároveň pracovat jako řešitel, má mít obě role.

| Viditelnost | Zamýšlený přístup |
|---|---|
| public | přihlášení uživatelé podle policy |
| internal | zadavatel, solveři, admini |
| private | zadavatel, řešitel, admini |

Skutečná autorizace je vynucená Laravel policies. Watcher záznam sám o sobě nesmí dát přístup k privátnímu ticketu.

```mermaid
flowchart TD
    Request[Požadavek na přístup k ticketu] --> Policy[Laravel policy]
    Policy --> Visibility{Viditelnost ticketu}
    Visibility --> Public[Public]
    Visibility --> Internal[Internal]
    Visibility --> Private[Private]
    Public --> PublicAccess[Přihlášení uživatelé podle policy]
    Internal --> InternalAccess[Zadavatel, solveři, admini]
    Private --> PrivateAccess[Zadavatel, řešitel, admini]
    Watcher[Watcher záznam] -. nedává přístup k private ticketu .-> Policy
```

## Komentáře, interní poznámky a přílohy

Veřejné komentáře jsou součástí konverzace viditelné zadavateli. Veřejný komentář může mít až dvě úrovně veřejných odpovědí; hlubší vnořená vlákna nejsou záměrně součástí workflow. Interní poznámky jsou pracovní kontext pouze pro oprávněné řešitele a adminy. Tyto dvě komunikační vrstvy musí zůstat oddělené.

Textová pole popisu, veřejných komentářů a interních poznámek zůstávají běžnými textovými poli. Při vložení se adresy začínající `http://` nebo `https://` označí jako bezpečné aktivní odkazy. Klávesové zkratky `Ctrl+B`, `Ctrl+I` a `Ctrl+U` vloží omezené značky pro tučné písmo, kurzívu a podtržení; nejde o plnohodnotný editor ani obecnou podporu Markdownu.

Přílohy mohou patřit k ticketu nebo k veřejnému komentáři. Soubory příloh se ukládají mimo public webroot a náhled/stahování prochází přes Laravel controllery s kontrolou oprávnění.

```mermaid
flowchart TD
    Ticket[Ticket] --> PublicComments[Veřejné komentáře]
    Ticket --> InternalNotes[Interní poznámky]
    Ticket --> AttachmentMetadata[Metadata příloh]
    AttachmentMetadata --> PrivateStorage[Neveřejné úložiště]
    PublicComments --> PublicReplies[Veřejné odpovědi až do dvou úrovní]
    PublicComments --> RequesterVisible[Konverzace viditelná zadavateli]
    PublicReplies --> RequesterVisible
    InternalNotes --> StaffOnly[Interní kontext pro pracovníky]
    PrivateStorage --> Controller[Autorizovaný controller pro náhled/stahování]
    Controller --> Browser[Prohlížeč]
```

## Tok e-mailů

Odchozí e-mailové notifikace jsou běžná funkcionalita. Laravel odesílá notifikace přes nastavený mail transport. Příjemci se vybírají podle typu události, deduplikují se a filtrují přes aktuální oprávnění ticketu. Interní poznámky neposílají běžné ticketové notifikace.

Webové rozhraní má samostatný přehled nepřečtených aktivit. Nejde o realtime kanál; aplikace ukládá záznamy aktivit ticketů a per-user read state, aby uživatelé viděli komentáře a změny ticketů, které ještě neotevřeli. Počty jsou omezené na tickety, kde je uživatel zadavatel, řešitel nebo sledující a zároveň projde aktuálními policy kontrolami. Interní poznámky se počítají pouze uživatelům, kteří je smějí vidět. Prohlížeč může používat lehký polling k aktualizaci indikátoru aktivit v hlavičce a k zobrazení ruční výzvy k obnovení přehledové/detailní stránky, pokud se objeví nová viditelná aktivita.

Inbound Maildir reply processing je experimentální funkcionalita ve vývoji. Zamýšlená první verze zpracovává pouze odpovědi na existující ticket notifikace a ukládá platné odpovědi jako veřejné komentáře.

Příchozí e-mail:

- nezakládá nové tickety;
- nemění stav, prioritu, řešitele, kategorii ani viditelnost;
- nepotvrzuje ani nevrací resolved workflow;
- neimportuje přílohy.

Přílohy je nutné nahrávat přes webové UI. Produkční použití inbound mailu vyžaduje end-to-end ověření mail routingu, chování MTA/Postfixu, oprávnění Maildiru a bezpečnostní gateway.

```mermaid
flowchart LR
    TicketEvent[Událost ticketu] --> NotificationService[Notification service]
    NotificationService --> PermissionFilter[Filtr oprávnění příjemců]
    PermissionFilter --> Mailer[Laravel mailer]
    Mailer --> SMTP[SMTP relay / mail server]
    SMTP --> Recipient[Příjemce]

    Recipient -. volitelná odpověď .-> Gateway[Mail gateway / routing]
    Gateway -. experimentální .-> Maildir[Lokální Maildir]
    Maildir -. scheduler polling .-> InboundProcessor[Inbound reply processor]
    InboundProcessor -. validní odpověď .-> PublicComment[Veřejný komentář ticketu]
```

Spodní inbound větev je experimentální a nemá být brána jako plně ověřená produkční cesta příjmu e-mailů bez testování v konkrétním nasazení.

## Scheduler

Laravel scheduler má v produkci běžet pravidelně. Zajišťuje opakované příkazy, například:

- automatické uzavření vyřešených ticketů po nastavené lhůtě;
- připomínky očekávaného termínu vyřešení;
- volitelný inbound Maildir polling.

Inbound polling command nic neudělá, pokud není inbound mail výslovně zapnutý. Nastavení scheduleru je odpovědnost nasazení.

## Hranice konfigurace

Aplikační konfigurace patří do `.env` a Laravel config souborů. Skutečná tajemství se nesmí commitovat.

Nasazení a serverová konfigurace zůstávají mimo aplikaci:

- web server;
- PHP-FPM;
- databázový server;
- mail server / MTA;
- firewall;
- SELinux/AppArmor nebo jiné MAC politiky;
- vlastnictví a oprávnění souborů.

Veřejná dokumentace musí používat bezpečné placeholdery a nesmí obsahovat skutečné provozní hodnoty.

## Návrhové zásady

- Jednoduchý konvenční Laravel.
- Blade šablony, žádný SPA frontend.
- Kompatibilita s MariaDB/MySQL.
- Obecná LDAP kompatibilní autentizace.
- Žádná pevná vazba na jednu organizaci nebo LDAP vendor.
- Žádné nové balíčky bez jasné potřeby.
- Striktní policy-based autorizace.
- Viditelnost public/internal/private nesmí regresovat.
- Veřejné komentáře a interní poznámky musí zůstat oddělené.
