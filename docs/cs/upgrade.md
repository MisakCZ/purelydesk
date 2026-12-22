# Aktualizace existující instalace

Tento kontrolní postup je určen správci, který má aktualizaci schválenou. Pro novou instalaci použijte [Instalaci](installation.md), pro nastavení serveru [Nasazení](deployment.md). Kroky nespouštějte bez dozoru ani na produkci před ověřením stejného vydání v odděleném prostředí.

## 1. Identifikace a ověření vydání

- Zaznamenejte instalovaný tag/commit, schválený cílový tag/commit, verzi PHP a databáze, stav migrací a uspořádání úložiště.
- Používejte přesné lock soubory Composeru a npm schváleného vydání. Na produkčním serveru neaktualizujte závislosti ani je znovu nevybírejte.
- Frontend sestavte v čistém checkoutu přesného schváleného commitu. Použijte podporované PHP (8.4.1+ v řadě 8.x) a Node podle [Instalace](installation.md). Ověřte shodu zdrojů, hashů locků, auditů, CI a artefaktu; uložte kontrolní součet artefaktu.
- Následující příkazy jsou určeny výhradně pro **izolované prostředí sestavení a testování**, nikoli pro instalovanou aplikaci a její databázi:

```bash
composer validate --strict
composer audit --locked
composer audit --locked --no-dev
composer install --no-interaction --prefer-dist
test ! -e .env && test ! -f bootstrap/cache/config.php || exit 1
printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)" > .env
composer test-safety
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= MAIL_MAILER=array php artisan test
npm audit
npm ci --ignore-scripts --no-audit --no-fund
npm run build
```

Testovací checkout musí mít jednorázový aplikační klíč a žádnou cache konfigurace. Nikdy nevypínejte ani neobcházejte ochranu testovací databáze. Ověřte Vite manifest a odkazované soubory. Schválený build dále neměňte.

## 2. Nastavení a možnost obnovy

Před migrací či přepnutím verze:

- Připravte oddělenou instalaci DEV s izolovanou databází, testovacími LDAP identitami, úložištěm příloh a poštou pouze pro testery. Nepřenášejte skutečná produkční tajemství ani osobní údaje do testů.
- Vytvořte vzájemně konzistentní chráněné zálohy databáze, neveřejných příloh, stávajících souborů aplikace a konfigurace. Ověřte obnovu v izolaci, zaznamenejte identifikátory, kontrolní součty, bod obnovy a volné místo.
- Při aktualizaci zachovejte stávající aplikační klíč. Nepřepisujte environment soubor a nespouštějte demo ani počáteční seedery nad existující instalací.
- Ověřte LDAPS nebo StartTLS s důvěryhodným certifikátem, čtecí účet, stabilní jedinečný identifikátor uživatele a úplné DN skupin. Viz [LDAP](ldap.md).
- Ověřte HTTPS, bezpečné session cookies, neveřejné úložiště a existující cesty příloh. Demo a vývojová náhradní identita zůstávají na produkci vypnuté.
- Ponechte `HELPDESK_INBOUND_MAIL_ENABLED=false`. Příchozí e-mail je experimentální a vyžaduje samostatné ověření a schválení.
- Porovnejte migrační soubory vůči **skutečně instalované** verzi a zaznamenejte `php artisan migrate:status` na DEV. Pokud zbývají migrace, otestujte je na reprezentativní izolované databázi před plánováním aktualizace produkce.

## 3. Kontrolní seznam DEV

Zaznamenejte SPLNĚNO, NESPLNĚNO nebo NEOVĚŘENO s přesným SHA a identifikátorem artefaktu. Při nesplnění či neověření povinného bodu nepokračujte.

| Oblast | Očekávaný výsledek |
| --- | --- |
| Aktualizace | Zachovány tickety, účty, aktivity a přílohy; čekající migrace se chovají podle dokumentace. |
| LDAP | Důvěryhodné TLS a přihlášení běžných účtů; neplatná identita je odmítnuta, změny rolí a deaktivace se projeví podle očekávání. |
| Relace | Přihlášení, odhlášení, expirace, remember-me a bezpečné cookies odpovídají konfiguraci. |
| Autorizace | Zadavatel, jiný uživatel, řešitel, přiřazený řešitel a správce vidí pouze oprávněné tickety; veřejné komentáře a interní poznámky zůstávají oddělené. |
| Přílohy | Oprávněné stažení a povolené náhledy fungují u nových i existujících souborů; ostatní nemají přístup; úložiště není veřejné. |
| Notifikace | Pouze testovací příjemci; správné veřejné události, připomínky a dávky; interní poznámky negenerují externí poštu, diagnostika nezpřístupňuje obsah zpráv či tajemství. |
| UI a plánovač | Správa, formuláře, filtry, aktivity a obě jazykové verze fungují; úlohy odpovídají schválenému nastavení. |
| Příjem pošty | Vypnutý; případný pilot je samostatný úkol, nikoliv součást této akceptace. |

## 4. Schválená ruční aktualizace produkce

Pokračujte až po akceptaci DEV, ověřených zálohách a domluveném servisním okně. Podle platného provozního postupu zastavte zápisy a plánované/frontové úlohy, ověřte, že žádná úloha neběží. Předchozí aplikaci, assety a konfiguraci ponechte dostupné pro návrat.

1. Připravte přesné schválené vydání a odpovídající build mimo živý webroot. PHP závislosti nainstalujte z locku příkazem `composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist` do složky nové verze, ne aktualizací Composeru na produkci.
2. Zkontrolujte kontrolní součet vydání, neveřejné úložiště, oprávnění, konfiguraci a zachovaný aplikační klíč. Ponechte jen schválený místní branding. Znovu ověřte vypnutý příjem pošty.
3. Porovnejte stav migrací s otestovaným plánem. Aplikujte jen čekající samostatně schválené migrace v servisním okně. Neprovádějte čistou instalaci, seed, destruktivní reset ani bezpodmínečný rollback migrací.
4. Přepněte aplikaci společně s odpovídajícími assety zavedeným provozním postupem. Aktualizujte cache frameworku nové verze a obnovte workery dle běžného mechanismu nasazení. Cache nikdy nemažte kvůli obcházení pojistky testovací databáze.
5. Ověřte instalovanou revizi, manifest, dostupnost, oprávněné přihlášení a reprezentativní operace. Zkontrolujte logy a stav čekajících úloh bez zveřejnění tajemství. Teprve po úspěchu obnovte workery a přístup uživatelů.

STOP při odlišném SHA nebo kontrolním součtu, neúspěšném povinném auditu/testu, odlišných migracích, neověřené obnově zálohy, chybných oprávněních, ztrátě dat či neočekávané poště.

## 5. Návrat při neúspěchu

Ponechte servisní režim a zabraňte dalším zápisům i rozesílání. Pokud nedošlo ke změně schématu či dat, vraťte ověřenou předchozí aplikaci, assety a odpovídající konfiguraci a ověřte dostupnost a oprávnění. Pokud proběhly migrace či zápisy, pouhé vrácení kódu nestačí: použijte otestovaný schválený postup obnovy konzistentní databáze a příloh. Zachovejte diagnostické podklady a evidujte případná nová data po záloze; neztrácejte je bez rozhodnutí. Před obnovením přístupu a úloh ověřte vrácenou verzi a služby. Zaznamenejte čas, rozhodnutí, zálohu a schválení.
