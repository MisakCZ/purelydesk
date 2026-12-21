# E-mailové notifikace

PurelyDesk odesílá odchozí e-mailové notifikace přes standardní Laravel mail konfiguraci.

Zpracování příchozích odpovědí přes lokální Maildir je dokumentované jako experimentální funkcionalita ve vývoji. Je určeno pro pokročilejší nasazení, kde správce dokáže naroutovat dedikovanou reply adresu nebo reply doménu do lokálního MTA/Postfix Maildiru. Před produkčním použitím musí být ověřeno end-to-end.

## Zapnutí notifikací

```env
HELPDESK_MAIL_NOTIFICATIONS=true
```

Pokud je hodnota `false`, aplikace neposílá ticket notifikační e-maily a má dál normálně fungovat.

## Lokální Postfix relay

Běžné produkční nastavení je odesílání pošty na lokální Postfix na `127.0.0.1:25`:

```env
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=25
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_ENCRYPTION=null
MAIL_FROM_ADDRESS=helpdesk@example.org
MAIL_FROM_NAME="${APP_NAME}"
```

Postfix potom zajišťuje doručení pošty do skutečného cíle.

## Přímý SMTP relay

Pokud používáte vzdálený SMTP relay, nastavte Laravel přímo:

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.org
MAIL_PORT=587
MAIL_USERNAME=helpdesk@example.org
MAIL_PASSWORD=secret
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=helpdesk@example.org
MAIL_FROM_NAME="${APP_NAME}"
```

Použijte hodnoty dodané vaší poštovní platformou.

## Nastavení příjemců nových ticketů

```env
HELPDESK_NOTIFY_SOLVERS_ON_NEW_TICKETS=true
HELPDESK_NOTIFY_ADMINS_ON_NEW_TICKETS=false
```

Solveři mohou být defaultně notifikováni o nových veřejných a interních ticketech. Admini defaultně nejsou notifikováni o každém novém ticketu, i když vidí všechny tickety. Oprávnění ticket vidět není totéž jako notifikační preference.

Pokud je `HELPDESK_NOTIFY_ADMINS_ON_NEW_TICKETS=true`, admini mohou být přidáni do notifikací nově založených ticketů, ale příjemci se stále deduplikují a filtrují přes oprávnění ticketu.

## Model příjemců podle události ticketu

Příjemci ticketových notifikací závisí na typu události:

- Nový ticket: zadavatel dostane potvrzení o založení. Uživatelé ve frontě solverů dostanou notifikaci jen při `HELPDESK_NOTIFY_SOLVERS_ON_NEW_TICKETS=true`. Admini dostanou notifikaci jen při `HELPDESK_NOTIFY_ADMINS_ON_NEW_TICKETS=true`. Existující řešitel nebo watcher záznam nejsou samy o sobě obecným důvodem pro notifikaci o novém ticketu.
- Veřejný komentář: notifikaci dostane zadavatel, aktuální řešitel a sledující. Autor komentáře je vyloučen. Pokud jde o odpověď na existující veřejný komentář, posuzuje se jako příjemce také autor rodičovského komentáře a následně projde stejnou deduplikací a filtrováním oprávnění.
- Změna řešitele: notifikaci dostane zadavatel a nový řešitel. Pokud si aktér přiřadí ticket sám sobě, e-mail o změně řešitele se mu neposílá.
- Ruční změna očekávaného termínu vyřešení: notifikaci dostane pouze zadavatel. Pokud je zadavatel zároveň aktér, e-mail se mu neposílá.
- Připomínky blížícího se nebo překročeného očekávaného termínu vyřešení: notifikaci dostane pouze aktuální řešitel. Zadavatelé, admini ani sledující tyto připomínky nedostávají.
- Změny statusu, vyřešeno, uzavřeno, problém trvá a automatické uzavření: posuzuje se zadavatel, řešitel a sledující. Aktér je vyloučen, pokud existuje; automatické uzavření aktéra nemá.
- Interní poznámky neodesílají outbound ticketové notifikace.

Všechny seznamy příjemců se před odesláním deduplikují a filtrují přes aktuální policy viditelnosti ticketu.

Standardní ticketová notifikace v těle rozlišuje autora konkrétní události (`Od`) a aktuálního zadavatele ticketu (`Zadavatel`). Dále obsahuje číslo a předmět ticketu a relevantní popis nebo obsah události.

## Filtrování podle oprávnění

Příjemci notifikací jsou filtrováni přes aktuální pravidla viditelnosti ticketů:

- Veřejné tickety mohou notifikovat oprávněného zadavatele, řešitele, sledující a nakonfigurovanou frontu solverů.
- Interní tickety nenotifikují nesouvisející běžné uživatele.
- Privátní tickety nenotifikují sledující, kteří k nim jinak nemají přístup.

Tím se zabrání úniku informací o privátních ticketech přes watcher záznam.

## Krátkodobé slučování notifikací

PurelyDesk může spojit běžné solverovy aktivity u jednoho ticketu pro jednoho zadavatele do jediného e-mailu. Slučování zohledňuje konkrétního příjemce: stejná změna může být zařazena do souhrnu pro zadavatele a současně okamžitě odeslána nově přiřazenému řešiteli jako provozní notifikace.

```env
HELPDESK_MAIL_BATCH_NOTIFICATIONS=true
HELPDESK_MAIL_BATCH_QUIET_MINUTES=10
HELPDESK_MAIL_BATCH_MAX_MINUTES=30
HELPDESK_MAIL_BATCH_ACTION_GRACE_MINUTES=3
```

Při zapnutém slučování se pro zadavatele seskupují solverovy změny řešitele, všechny běžné změny statusu, běžné úpravy ticketu, veřejné komentáře a ruční změny očekávaného termínu podle kombinace `ticket + příjemce`. Každý veřejný komentář zůstává samostatnou chronologickou položkou s autorem, časem a obsahem. Běžné mezistavy včetně `waiting_third_party` používají nakonfigurovanou quiet period od poslední události. Dávka se nikdy neodloží za maximální dobu počítanou od první události.

Události `waiting_user`, `resolved` a `closed` místo odeslání e-mailu přímo ve webovém requestu aktivují krátkou dokončovací grace period. Řešitel tak může do stejného souhrnu doplnit bezprostředně následující vysvětlující komentář. Událost aktivující grace period je součástí dávky a další slučované události vstoupí do stejné dávky, aniž by původní grace deadline prodloužily. Výsledný čas odeslání je nejbližší z aktuálního quiet deadline, maximálního deadline dávky a action grace deadline. Souhrn uvádí čekání na odpověď zadavatele pouze tehdy, pokud je `waiting_user` stále aktuálním stavem ticketu.

`HELPDESK_MAIL_BATCH_ACTION_GRACE_MINUTES` nastavuje toto dokončovací okno a aplikace hodnotu omezuje na 1–15 minut. Souhrn po dosažení výsledného času `send_after` odesílá Laravel scheduler, nikoli HTTP request.

Okamžitě se nadále odesílají:

- potvrzení nového ticketu a notifikace solverové frontě;
- notifikace nově přiřazenému řešiteli;
- veřejné komentáře zadavatele směrem k aktuálnímu řešiteli, včetně experimentálních inbound odpovědí;
- `problem_persists` směrem k řešiteli;
- připomínky blížícího se a překročeného očekávaného termínu;
- upozornění na odmítnuté inbound přílohy a další provozní varování.

Interní poznámky nikdy nevytvářejí odchozí e-mail ani položku veřejné dávky. Existující výběr příjemců stále vylučuje aktéra, deduplikuje adresy a ověřuje viditelnost ticketu ještě před zařazením události. Bezprostředně před odesláním aplikace znovu ověří, že příjemce stále existuje, je aktivní, má platnou e-mailovou adresu a může ticket zobrazit podle aktuální `TicketPolicy`. Pokud kontrola neprojde, dávka se potlačí; to je důležité zejména po změně účastníků privátního ticketu.

Laravel scheduler spouští každou minutu `helpdesk:send-pending-notification-batches`. Neúspěšné synchronní SMTP odeslání zůstane připravené k pozdějšímu opakování; command si dávku před odesláním atomicky rezervuje, aby ji opakované nebo souběžné běhy neodeslaly dvakrát. Queue worker není potřeba a odeslání po akčním stavu neprovádí SMTP operaci uvnitř webového requestu.

Hodnota `HELPDESK_MAIL_BATCH_NOTIFICATIONS=false` zachová okamžité odesílání každé jednotlivé události. Globální `HELPDESK_MAIL_NOTIFICATIONS=false` nadále vypíná všechny standardní ticketové e-mailové notifikace.

## Jednorázová připomenutí čekacích stavů

```env
HELPDESK_WAITING_STATUS_REMINDERS=true
HELPDESK_WAITING_STATUS_REMINDER_DAYS=5
```

Při `HELPDESK_WAITING_STATUS_REMINDERS=true` odešle scheduler po uplynutí `HELPDESK_WAITING_STATUS_REMINDER_DAYS` kalendářních dní jedno připomenutí, pokud ticket stále zůstává v příslušném čekacím stavu. U stavu `waiting_user` je příjemcem pouze zadavatel. U stavu `waiting_third_party` je příjemcem pouze aktuální přiřazený uživatel s rolí solver. Příjemce musí být aktivní, mít e-mail a stále smět ticket zobrazit.

Připomenutí se v jednom čekacím cyklu odešle pouze jednou. Opuštění čekacího stavu čekající připomenutí zruší; pozdější návrat do stejného nebo druhého čekacího stavu založí novou lhůtu. Command `helpdesk:send-waiting-status-reminders` spouští Laravel scheduler každou hodinu. Při nasazení migrace dostanou již čekající tickety bezpečně novou plnou nakonfigurovanou lhůtu od okamžiku migrace, aby nevznikla okamžitá vlna starých připomenutí.

## Experimentální příchozí odpovědi z lokálního Maildiru

Příchozí odpovědi se zpracovávají z lokálního Postfix Maildiru. Aplikace nepoužívá IMAP. Tato funkcionalita je experimentální a aktuálně převádí pouze validní odpovědi na notifikace existujících ticketů na veřejné komentáře u existujících ticketů.

Očekávaný tok:

- Laravel odešle ticket notifikaci přes nastavený mail transport, často lokální Postfix.
- Notifikace obsahuje tokenizovanou adresu `Reply-To`, například `helpdesk-replies+TOKEN@helpdesk.example.org`.
- Uživatel odpoví na e-mail.
- MTA/Postfix doručí odpověď do lokálního Maildiru.
- Laravel scheduler spustí `helpdesk:fetch-inbound-mail`.
- Command přečte zprávy z `Maildir/new` a `Maildir/cur`.
- Validní odpovědi se uloží jako veřejné komentáře k ticketu.
- Zpracované zprávy se přesunou do `Processed`.
- Chybné, ignorované, duplicitní nebo neoprávněné zprávy se přesunou do `Failed`.

### Routování reply domény na helpdesk server

Aplikace generuje reply adresy ve tvaru:

```text
helpdesk-replies+TOKEN@helpdesk.example.org
```

Doména `helpdesk.example.org` musí být routována na SMTP server běžící na helpdesk serveru. Lokální Postfix na helpdesk serveru potom zprávu uloží do nakonfigurovaného Maildiru. Bez tohoto mail routingu se odpovědi uživatelů na helpdesk server nikdy nedostanou a v Maildiru se neobjeví žádné soubory.

Běžné možnosti routování:

- Interní DNS/MX záznam pro `helpdesk.example.org` směřující na helpdesk SMTP server.
- Transport nebo routing pravidlo na centrálním SMTP relay.
- Pravidlo v poštovním systému nebo bezpečnostní gateway.
- Vendor-specific routing, například GroupWise/GWIA `route.cfg`.

GroupWise/GWIA podporuje `route.cfg` pro routování vybraných SMTP destinací na konkrétní hosty. Soubor se umisťuje do adresáře `domain/wpgate/gwia`.

Příklad:

```text
helpdesk.example.org [192.0.2.10]
```

IP adresa se zapisuje do hranatých závorek. Po změně `route.cfg` restartujte GWIA. Přesná cesta a název služby závisí na instalaci GroupWise.

Po nastavení routování otestujte spojení z mail relay nebo GWIA serveru:

```bash
nc -v helpdesk.example.org 25
telnet helpdesk.example.org 25
```

Úspěšné doručení má vytvořit soubor v `/var/lib/helpdesk-mail/Maildir/new`.

### Doporučená struktura Maildiru

Použijte tuto strukturu:

```text
/var/lib/helpdesk-mail/
├── Maildir/
│   ├── cur/
│   ├── new/
│   └── tmp/
├── Processed/
└── Failed/
```

Samotný `Maildir` obsahuje pouze standardní adresáře `cur`, `new` a `tmp`. `Processed` a `Failed` jsou pracovní složky aplikace vedle `Maildiru`, ne uvnitř něj. Nové zprávy doručené Postfixem se obvykle objeví v `Maildir/new`; aplikace čte také `Maildir/cur`.

### Vytvoření lokálního mail uživatele

Vytvořte samostatného lokálního uživatele pro doručování do Maildiru:

```bash
sudo useradd -r -m -d /var/lib/helpdesk-mail -s /usr/sbin/nologin helpdesk-mail

sudo -u helpdesk-mail mkdir -p /var/lib/helpdesk-mail/Maildir/{cur,new,tmp}
sudo -u helpdesk-mail mkdir -p /var/lib/helpdesk-mail/Processed
sudo -u helpdesk-mail mkdir -p /var/lib/helpdesk-mail/Failed

sudo chown -R helpdesk-mail:helpdesk-mail /var/lib/helpdesk-mail
```

Konkrétní názvy uživatele a skupiny jsou věcí nasazení. Nepoužívejte osobní uživatelský účet.

### Oprávnění pro PHP a scheduler

Uživatel, pod kterým běží Laravel scheduler, musí umět číst Maildir a přesouvat soubory do `Processed` a `Failed`. Obvykle jde o PHP-FPM nebo web server uživatele. Časté názvy jsou `www-data`, `nginx`, `apache` nebo distribuční varianta. Na SLES/openSUSE to může být `wwwrun`.

Příklad pro Debian/Ubuntu-like systémy:

```bash
sudo setfacl -R -m u:www-data:rwx /var/lib/helpdesk-mail
sudo setfacl -R -d -m u:www-data:rwx /var/lib/helpdesk-mail
```

Příklad pro SLES/openSUSE:

```bash
sudo setfacl -R -m u:wwwrun:rwx /var/lib/helpdesk-mail
sudo setfacl -R -d -m u:wwwrun:rwx /var/lib/helpdesk-mail
```

Název uživatele upravte podle účtu, pod kterým běží `php artisan schedule:run`.

### Postfix Maildir delivery

Zapněte doručování do Maildiru a plus addressing:

```bash
sudo postconf -e 'home_mailbox = Maildir/'
sudo postconf -e 'recipient_delimiter = +'
```

`recipient_delimiter = +` je nutný nebo silně doporučený pro reply tokeny. Aplikace generuje reply adresy ve tvaru `base+token@domain`.

### Varianta s lokálním aliasem

Pro jednoduchý lokální alias přidejte do `/etc/aliases`:

```text
helpdesk-replies: helpdesk-mail
```

Potom obnovte aliasy a reloadujte Postfix:

```bash
sudo newaliases
sudo systemctl reload postfix
```

### Varianta s virtual alias doménou

Pro samostatnou reply doménu použijte virtual alias domain. Příklad používá `texthash`, protože některé distribuce nemají podporu Postfix hash map nainstalovanou defaultně:

```bash
sudo postconf -e 'virtual_alias_domains = helpdesk.example.org'
sudo postconf -e 'virtual_alias_maps = texthash:/etc/postfix/virtual'
```

Příklad `/etc/postfix/virtual`:

```text
@helpdesk.example.org helpdesk-mail@localhost
```

Ověření a reload:

```bash
sudo postfix check
sudo systemctl reload postfix
```

Pokud chcete použít `hash:/etc/postfix/virtual`, může být potřeba balík typu `postfix-hash` nebo jeho obdoba pro danou distribuci a následně `postmap /etc/postfix/virtual`.

Adresu mapujte na lokální cíl, například `helpdesk-mail@localhost`. Mapování jen na `helpdesk-mail` se na některých systémech může přepsat přes `myorigin` a zpráva může odejít zpět ven přes externí relay.

### Bezpečnost Postfixu

Postfix nesmí být open relay. Pokud helpdesk server přijímá poštu pouze z jiného důvěryhodného relay serveru nebo gateway, omezte port 25 firewallem jen na důvěryhodné interní mail relay nebo gateway IP adresy. Server má přijímat pouze doménu nebo adresu určenou pro inbound odpovědi.

Obecný základ:

```bash
sudo postconf -e 'mynetworks = 127.0.0.0/8 [::1]/128'
sudo postconf -e 'smtpd_relay_restrictions = permit_mynetworks, reject_unauth_destination'
```

Konkrétní nastavení závisí na topologii pošty. Po změnách kontrolujte Postfix logy.

### Laravel konfigurace

Příchozí odpovědi jsou volitelné, experimentální a defaultně vypnuté:

```env
HELPDESK_INBOUND_MAIL_ENABLED=false
HELPDESK_INBOUND_MAIL_DRIVER=maildir
HELPDESK_INBOUND_REPLY_ADDRESS=helpdesk-replies@helpdesk.example.org
HELPDESK_INBOUND_USE_PLUS_ADDRESSING=true
HELPDESK_INBOUND_MAILDIR_PATH=/var/lib/helpdesk-mail/Maildir
HELPDESK_INBOUND_MAILDIR_PROCESSED_PATH=/var/lib/helpdesk-mail/Processed
HELPDESK_INBOUND_MAILDIR_FAILED_PATH=/var/lib/helpdesk-mail/Failed
HELPDESK_INBOUND_MAILDIR_MAX_MESSAGES=50
HELPDESK_INBOUND_IMPORT_ATTACHMENTS=false
HELPDESK_INBOUND_NOTIFY_REJECTED_ATTACHMENTS=true
```

Token se nedává do `HELPDESK_INBOUND_REPLY_ADDRESS`. Aplikace token generuje automaticky přes plus addressing. `HELPDESK_INBOUND_MAIL_ENABLED` ponechte `false`, pokud výslovně netestujete doručení do Maildiru a routing reply adresy/domény.

Po změně `.env` vyčistěte Laravel cache konfigurace:

```bash
php artisan config:clear
php artisan optimize:clear
```

Ruční spuštění polleru:

```bash
php artisan helpdesk:fetch-inbound-mail
```

S vypnutým inboundem má command skončit úspěšně a nic nezpracovat. Po zapnutí inbound mailu čte maximálně `HELPDESK_INBOUND_MAILDIR_MAX_MESSAGES` zpráv za jeden běh.

V produkci spouštějte Laravel scheduler každou minutu. Scheduler spouští `helpdesk:fetch-inbound-mail` každých pět minut a každou minutu kontroluje připravené dávky notifikací. Cron a systemd timer jsou popsané v dokumentu [Nasazení](deployment.md).

### Reply tokeny a autorizace

Odchozí ticket notifikace obsahují tokenizovanou adresu `Reply-To` pouze tehdy, když je zapnutý inbound mail a zároveň plus addressing:

```text
helpdesk-replies+<token>@helpdesk.example.org
```

Token je přenosný přístupový údaj pro jeden ticket a jednoho příjemce s platností 30 dní. Nová notifikace prošlý token obnoví; u staršího vlákna pak použijte odkaz na web nebo novou notifikaci. Odpovědi s tokenem nepřeposílejte. Shoda adresy v `From` určuje očekávaný aktivní účet, ale **není** nezávislým důkazem pravosti odesílatele. Zápis do Maildir vyhraďte důvěryhodné doručovací službě a ověřování odesílatele vynucujte na poštovní bráně. Příchozí e-mailové odpovědi ponechte vypnuté do ověření této hranice mimo produkci.

Odpověď vyžaduje jediný token v nastavené plus adrese. Nestačí předmět ani token vložený do předmětu či těla. Pokud předmět obsahuje rozpoznanou značku ticketu, musí souhlasit s tokenem. Platí aktuální oprávnění k veřejnému komentáři u veřejných, interních i soukromých ticketů. Přijatý e-mail přidá pouze veřejný komentář; nezakládá ani nemění ticket a nevytváří interní poznámku. Pokud plus adresování není dostupné nebo je vypnuté, komentujte přes odkaz na web.

Příjem deduplikuje schválené odpovědi podle ticketu, účtu a Message-ID (nebo podle přesného obsahu zprávy, pokud použitelné ID chybí). Komentář, aktivita a přijetí se potvrzují společně; oznámení následují až poté. Selhání oznámení nevytvoří druhý komentář. Nejde o frontu zaručující doručení oznámení.

Pokud je `HELPDESK_INBOUND_MAIL_ENABLED=false`, odchozí ticket notifikace neobsahují reply marker a nepoužívají tokenizovaný `Reply-To`. Uživatelé mají komentáře doplňovat přes webový detail ticketu. Inbound odpovědi zapněte až po otestování Maildir doručování a mail routingu od začátku do konce.

Pokud je inbound mail zapnutý, tělo notifikace obsahuje lokalizovaný reply marker:

```text
Odpovězte nad tento řádek.
```

Inbound parser se snaží uložit pouze text nad tímto markerem a neimportovat citovanou historii konverzace.

### Přílohy v příchozích e-mailech

Přílohy z příchozích e-mailů se v první verzi neimportují:

```env
HELPDESK_INBOUND_IMPORT_ATTACHMENTS=false
HELPDESK_INBOUND_NOTIFY_REJECTED_ATTACHMENTS=true
```

Pokud validní odpověď obsahuje skutečné přílohy, text odpovědi se přesto uloží jako veřejný komentář. Ke komentáři se přidá lokalizovaná poznámka, že přílohy nebyly importovány a mají se nahrát přímo v detailu ticketu. Pokud je zapnuto upozornění, odesílatel dostane krátký e-mail o odmítnutí příloh. Toto upozornění se posílá pouze odesílateli, používá hlavičky pro potlačení automatických odpovědí a nepoužívá tokenizovanou reply adresu, aby nevznikaly mail loop.

Inline loga v podpisech, tracking pixely a nepojmenované inline obrázky se ignorují, pokud je lze rozumně rozlišit.

### Omezení experimentálních příchozích odpovědí

- Příchozí e-mail může pouze přidat veřejný komentář k existujícímu ticketu.
- Nezakládá nové tickety.
- Nemění stav, prioritu, řešitele, kategorii ani viditelnost.
- Nepotvrzuje ani nevrací resolved workflow.
- Neimportuje přílohy z e-mailu.
- Přílohy musí uživatel nahrát přes webové rozhraní.
- Routing e-mailů, doručení přes gateway, konfiguraci Postfixu, filesystem permissions a SELinux/AppArmor pravidla musí ověřit správce konkrétního nasazení.

### Test doručení do Maildiru

Pošlete testovací zprávy na reply adresu:

```bash
echo "Test inbound reply" | mail -s "Inbound test" helpdesk-replies@helpdesk.example.org
echo "Test plus token" | mail -s "Inbound plus test" helpdesk-replies+abc123@helpdesk.example.org
```

Zkontrolujte Maildir a Postfix log:

```bash
find /var/lib/helpdesk-mail/Maildir/new -type f -ls
sudo journalctl -u postfix -f
```

Očekávaný výsledek:

- Zpráva se objeví v `Maildir/new`.
- V Postfix logu je lokální doručení, typicky `relay=local`.
- Zpráva se neposílá přes externí `relayhost`.

### SELinux, AppArmor a MAC politiky

Pokud Postfix hlásí chybu typu:

```text
maildir delivery failed: Permission denied
```

a ruční test zápisu funguje:

```bash
sudo -u helpdesk-mail touch /var/lib/helpdesk-mail/Maildir/tmp/test-write
```

pak problém nemusí být v běžných Unix oprávněních. Zkontrolujte SELinux, AppArmor nebo jinou mandatory access control politiku.

SELinux diagnostika:

```bash
getenforce
ls -Zd /var/lib/helpdesk-mail /var/lib/helpdesk-mail/Maildir /var/lib/helpdesk-mail/Maildir/tmp
```

Dočasný SELinux test:

```bash
sudo chcon -R -t mail_spool_t /var/lib/helpdesk-mail
```

Trvalejší SELinux konfigurace, pokud je dostupný `semanage`:

```bash
sudo semanage fcontext -a -t mail_spool_t '/var/lib/helpdesk-mail(/.*)?'
sudo restorecon -Rv /var/lib/helpdesk-mail
```

`chcon` je vhodný pro test, ale může být přepsán relabelingem. `semanage fcontext` plus `restorecon` je trvalejší řešení. SELinux typy a balíčky se liší podle distribuce. U AppArmor je potřeba upravit profil MTA nebo local delivery agenta.

### Troubleshooting

- Lokální příkaz `mail` funguje, ale skutečné odpovědi uživatelů se v Maildiru neobjevují: chybějící část je obvykle externí mail routing na helpdesk server.
- Zkontrolujte logy mail gateway, centrálního relay nebo GWIA.
- Zkontrolujte Postfix journal na helpdesk serveru.
- Zkontrolujte firewall mezi mail gateway a helpdesk serverem.
- Zkontrolujte `route.cfg`, transport mapu nebo DNS MX záznamy pro reply doménu.
- Pošta odchází ven místo lokálního doručení: zkontrolujte `virtual_alias_domains`, `virtual_alias_maps` a lokální cíl aliasu, například `helpdesk-mail@localhost`.
- Postfix hlásí `unsupported dictionary type: hash`: použijte `texthash` nebo nainstalujte distribuční balík s podporou Postfix hash map.
- Maildir delivery končí `Permission denied`: zkontrolujte Unix oprávnění, otestujte `touch` jako mailbox uživatel a potom zkontrolujte SELinux/AppArmor/MAC politiku.
- E-mail se objeví v Maildiru, ale Laravel ho nezpracuje: zkontrolujte `HELPDESK_INBOUND_MAIL_ENABLED`, práva web/PHP uživatele, spusťte `php artisan helpdesk:fetch-inbound-mail` ručně, zkontrolujte `incoming_emails` a adresáře `Processed` / `Failed`.
- Odpověď nevytvoří komentář: ověřte `Reply-To` token, ujistěte se, že `From` odpovídá `users.email`, a potvrďte, že uživatel má oprávnění `view` a `commentPublic` k ticketu.

## Notifikace resolved workflow

Workflow vyřešených ticketů používá stejný notifikační mechanismus a filtrování podle oprávnění:

- Když solver nebo admin označí ticket jako vyřešený, zadavatel dostane notifikaci a může v detailu potvrdit vyřešení nebo oznámit, že problém trvá.
- Když zadavatel potvrdí vyřešení, ticket se uzavře a obvyklí příjemci ticketu mohou dostat notifikaci podle svého přístupu.
- Když zadavatel oznámí, že problém trvá, ticket se vrátí do aktivního stavu a přiřazený řešitel / sledující mohou dostat notifikaci podle svého přístupu.
- Když `helpdesk:close-resolved-tickets` uzavře ticket automaticky, zadavatel, řešitel a oprávnění sledující mohou dostat standardní notifikaci o uzavření ticketu.

## Připomínky očekávaného termínu vyřešení

Pokud jsou zapnuté notifikace očekávaných termínů, scheduler může upozornit aktuálního řešitele na blížící se nebo překročený termín ticketu:

- Připomínka blížícího se termínu se pošle jednou, když je `expected_resolution_at` v nakonfigurovaném okně, výchozí hodnota je 24 hodin.
- Připomínka překročeného termínu se pošle po překročení `expected_resolution_at`.
- Připomínka překročeného termínu se opakuje nejvýše jednou za nakonfigurovaný interval, výchozí hodnota je 24 hodin, dokud je ticket aktivní a stále po termínu.
- Zadavatelé, admini ani sledující nejsou příjemci těchto připomínek.
- Zadavatel je notifikován samostatně, když solver nebo admin ručně změní očekávaný termín vyřešení.
- Řešitel by měl při posunu termínu doplnit srozumitelný důvod, ideálně veřejným komentářem, pokud ho má vidět zadavatel.

Relevantní proměnné prostředí:

```env
HELPDESK_EXPECTED_RESOLUTION_DEADLINE_NOTIFICATIONS=true
HELPDESK_EXPECTED_RESOLUTION_DUE_SOON_HOURS=24
HELPDESK_EXPECTED_RESOLUTION_OVERDUE_REPEAT_HOURS=24
```

Tyto připomínky vyžadují běžící Laravel scheduler. Naplánovaný command je `helpdesk:notify-expected-resolution-deadlines`.

## Test z Laravelu

Pro jednoduchý aplikační test použijte Laravel Tinker:

```bash
php artisan tinker
```

```php
Mail::raw('Helpdesk mail test', fn ($message) => $message->to('user@example.org')->subject('Helpdesk test'));
```

Použijte testovací adresu příjemce, ne osobní schránku skutečného uživatele, pokud to není záměr.

## Volitelný serverový test

Pokud je nainstalovaný `mail` nebo `mailx`, můžete otestovat lokální poštovní stack mimo Laravel:

```bash
echo "Helpdesk mail test" | mail -s "Helpdesk test" user@example.org
```

Tento test ověřuje serverovou poštovní cestu, ne aplikační logiku notifikací.
