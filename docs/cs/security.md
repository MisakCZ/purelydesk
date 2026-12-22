# Bezpečnost

Tento dokument shrnuje základní bezpečnostní doporučení pro provoz helpdesku.

## Produkční debug nastavení

Používejte:

```env
APP_ENV=production
APP_DEBUG=false
```

V produkci nikdy nespouštějte aplikaci se zapnutým debug režimem. Debug výstupy mohou odhalit cesty, environment hodnoty, SQL chyby a další citlivá data.

## HTTPS

V produkci používejte HTTPS. Přihlašovací údaje, session cookies, obsah ticketů, komentáře a stahované přílohy nesmí cestovat přes nešifrované HTTP.

Nastavení secure cookie přizpůsobte nasazení a případné reverzní proxy.

## LDAP bezpečnost

V produkci používejte LDAPS nebo StartTLS:

```env
LDAP_ENCRYPTION=ldaps
```

nebo:

```env
LDAP_ENCRYPTION=starttls
```

Používejte read-only LDAP bind účet. Pro LDAP vyhledávání nepoužívejte administrátorský účet.

Operační systém musí důvěřovat certifikační autoritě použité pro certifikát LDAP serveru.

## Tajné hodnoty

Do Gitu neukládejte skutečná tajemství:

- produkční `APP_KEY`
- databázová hesla
- LDAP bind heslo
- SMTP heslo
- privátní názvy serverů nebo interní hostname

Soubor `.env` nesmí být verzovaný. `.env.example` musí zůstat obecný a bezpečný.

## Přílohy

Přílohy jsou uložené mimo public webroot a poskytují se přes controller akce. Akce pro stažení a náhled musí před vrácením souboru kontrolovat oprávnění k ticketu.

Storage příloh nevystavujte jako veřejný adresář.

## Pravidla viditelnosti ticketů

Aplikace podporuje:

- `public`: viditelné pro přihlášené uživatele podle policy.
- `internal`: viditelné pro zadavatele, solvery a adminy.
- `private`: viditelné pro zadavatele, přiřazeného řešitele a adminy.

Watcher záznamy nikdy automaticky nepřidělují přístup k privátním ticketům.

Admini vidí všechny tickety, ale viditelnost pro admina automaticky neznamená, že admin dostává každou notifikaci. Výběr příjemců notifikací je řešen samostatně.

## Workflow vyřešených ticketů

Solveři a admini mohou označit ticket jako `resolved`. Zadavatel potom může potvrdit vyřešení nebo oznámit, že problém stále trvá. Pokud zadavatel nezareaguje před nastaveným termínem `auto_close_at`, plánovaný příkaz může ticket automaticky uzavřít.

Lhůta se nastavuje pomocí:

```env
HELPDESK_RESOLVED_AUTO_CLOSE_DAYS=5
```

V produkci spouštějte Laravel scheduler, aby mohl příkaz `helpdesk:close-resolved-tickets` zpracovávat vyřešené tickety po termínu. Příkaz ignoruje archivované tickety, zapisuje historii a používá stejná pravidla notifikací filtrovaná podle oprávnění jako ostatní ticket události.

## Zálohy

Zálohujte:

- databázi
- neveřejné storage příloh
- produkční environment konfiguraci uloženou mimo Git

Zálohy šifrujte, pokud obsahují obsah ticketů, osobní údaje nebo přílohy.

## Aktualizace závislostí

Závislosti revidujte a aktualizujte v izolované pracovní větvi, poté ověřte přesné lock soubory a testy. Na produkci instalujte pouze zamčené závislosti schváleného vydání; nespouštějte `composer update`. Viz [Aktualizace](upgrade.md).

### Limity obsahu a diagnostika pošty

Popis ticketu, komentář, interní poznámka a oznámení mají limit 16 000 znaků na vstup. HTML oznámení se znovu sestavuje jen z povolených prvků; výstup po sanitizaci nad 65 000 bajtů se odmítne. Pro příchozí poštu platí limit 26 MiB, 12 úrovní MIME pod kořenem a 100 částí včetně obálek. Pro text komentáře z e-mailu platí stejných 16 000 znaků. Selhání pošty se zaznamená pevným popisem a případně typem výjimky, bez textu výjimky či obsahu pošty. Staré logy a historická diagnostická data se nemění.

### Průběžné kontroly

GitHub CI kontroluje push do `main` a pull requesty s cílem `main` nebo `maintenance/sec-*`. Má pouze čtecí přístup k repozitáři, neponechává přihlašovací údaje po checkoutu, verze Actions připíná na commity a nevyužívá prostředí pro nasazení ani tajné hodnoty aplikace. Kontroluje změny commitů, prověřuje uzamčené Composer a npm závislosti, spouští ochranné kontroly testovací databáze a izolované PHP testy a porovnává dva frontendové buildy ze stejného lockfile a verze Node. Neúspěšný nebo nedostupný audit blokuje CI; podrobnosti ověřte v důvěryhodném neveřejném checkoutu přes `composer audit --locked` a `npm audit`. CI podrobné výsledky auditu nezveřejňuje.

Dependabot po sloučení konfigurace do výchozí větve navrhuje týdenní aktualizace Composer, npm a GitHub Actions. Jeho pull requesty podléhají revizi; konfigurace nezapíná auto-merge ani nemění nastavení repozitáře. Standardní testy zůstávají na SQLite `:memory:`, se syntetickými daty a poštou pouze v paměti. Testy opakovaných odpovědí a shody s ticketem nedokládají souběh na MariaDB; před zapnutím produkčního příjmu ověřte dva souběžné procesy v samostatně schváleném dočasném prostředí.
