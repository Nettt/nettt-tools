# Changelog

## 2026-12-30

- Beveiliging
    - Bestanden met een PHP-extensie ergens in de naam, zoals `foto.php.jpg`, worden op elke site geweigerd voordat ze worden opgeslagen. Dat geldt voor formulieren, uploads in het beheer en Livewire. De bezoeker krijgt een duidelijke melding bij het formulier, in het Nederlands of Engels. Gewone bestanden zoals `jaarverslag.2026.pdf` en `php-handleiding.pdf` werken zoals voorheen
    - De bescherming werkt vanzelf na `composer update nettt/nettt-tools` en een deploy. Het pakket moet wel in `require` staan en niet in `require-dev`. Per project uitzetten kan alleen met `uploads.block_php_extensions` in `config/nettt-tools.php`
    - Bij formulieren op Statamic 5 kon een bezoeker de controle van velden overslaan door een extra header mee te sturen. Dat kan niet meer. Controle van velden tijdens het invullen blijft werken
- Envoyer
    - De commando's voor vm06 werken nu via de Nettt MCP. Je logt één keer per Mac in met `php artisan nettt:mcp-login`: de browser opent, je geeft toegang en daarna werkt het in elk project. Je hoeft niets te kopiëren en de sleutel van Envoyer hoeft niet meer in de `.env` van elke site te staan
    - Ben je nog niet ingelogd, dan biedt het commando aan om dat meteen te doen en gaat het daarna verder. Zonder iemand achter het toetsenbord stopt het voordat er iets wijzigt, en noemt het de opdracht om in te loggen. Een domeinwissel slaat Envoyer dus niet meer over als je geen toegang hebt
    - Met `php artisan nettt:mcp-test` zie je op wiens naam deze Mac is ingelogd, met `php artisan nettt:mcp-logout` log je uit
    - Projecten met `ENVOYER_API_TOKEN` blijven voorlopig werken op een Mac die nog niet is ingelogd. Het commando meldt dan hoe je overstapt
    - Voordat instellingen van een site in Envoyer worden gewijzigd, zie je welke dat zijn en geef je akkoord. Zonder iemand achter het toetsenbord stopt het commando als `APP_KEY` verandert of als er instellingen verdwijnen
    - Geeft Envoyer geen duidelijk antwoord, dan zegt het commando dat je eerst moet kijken. Een nieuwe poging start geen tweede deployment als de eerste toch al liep
    - Bij een domeinwissel bleven de Composer-instellingen van het project in Envoyer niet altijd bewaard. Dat is opgelost
    - Een afgebroken domeinwissel vindt het project in Envoyer nu ook terug als het pad daar al was aangepast
    - Voor nieuwe sites maakt Envoyer verbinding met vm06 via het IPv4-adres `78.41.77.212` in plaats van `vm06.nettt.nl`. Via de naam koos Envoyer een IPv6-verbinding, die vm06 niet toelaat, waardoor deploys mislukten met "No route to host"
    - Staat de server van een bestaande site in Envoyer nog op `vm06.nettt.nl`, dan meldt een domeinwissel dat en noemt het juiste adres. De server zelf wordt niet ongemerkt aangepast
    - Het PHP-pad van de server staat bij nieuwe sites op `php`. Bij een domeinwissel blijft het bestaande PHP-pad bewaard, en een leeg PHP-pad wordt `php`. Met een leeg PHP-pad gaf Envoyer vaak "connection failed"
- De skill `nettt-snippet` is verwijderd omdat Nettt Snippets is gestopt. Bij de volgende `composer update nettt/nettt-tools` verdwijnt de skill ook uit het project

## 2026-12-29

- De projectmanagerskill in de projecten gebruikt voor eenvoudige klussen, zoals een tekstwijziging of een kleine stijlaanpassing, voortaan een goedkoper AI-model. Voor betalingen, inloggen, rechten, persoonsgegevens, datamigraties, controles en bij twijfel blijft het sterkste model in gebruik
- Na een deploy van een Statamic-site op vm06 kon de site oude inhoud uit de repository tonen in plaats van de inhoud uit het beheer, bijvoorbeeld een instelling die weer uit stond of een redirect die ontbrak. Elke deploy bouwt de inhoud nu opnieuw op uit het beheer voordat de nieuwe versie live gaat

## 2026-12-18

- Deploys en domeinwissels waarschuwen als de mailinstelling naar een lokale ontwikkelserver wijst. Nieuwe sites op vm06 gebruiken standaard de mailserver van vm06 als de lokale instelling ontbreekt of alleen voor ontwikkeling bedoeld is

## 2026-12-07

- Beveiliging
    - De skill `nettt-test-development` heeft een nieuwe stap Beveiliging met een eigen GO of NO-GO in het rapport. De stap valt de lokale site echt aan in plaats van alleen code te lezen. Het nieuwe hulpmiddel `security-probe.mjs` zoekt zelf alle invoer op (parameters in links, formuliervelden, delen van de URL, parameters die de code uitleest) en stuurt daar testwaarden naartoe. Komt zo'n waarde ongecodeerd terug, dan probeert het hulpmiddel in de browser of er echt script wordt uitgevoerd. Het werkt alleen op lokale `.test`-sites
    - Hetzelfde hulpmiddel controleert ook: invoer die wordt opgeslagen en later weer getoond, formulieren zonder CSRF-bescherming, doorverwijzingen naar vreemde websites, bestanden die niet openbaar mogen zijn (zoals `/.env` en `/.git/config`), foutpagina's met technische details, beveiligingsheaders en cookies, afgeschermde pagina's die zonder inloggen te openen zijn, uploads van gevaarlijke bestanden, het blokkeren na te veel inlogpogingen en SQL-fouten door vreemde invoer
    - Het tweede hulpmiddel `security-static.mjs` leest de templates en de code en wijst de plekken aan die een aanval kan missen, bijvoorbeeld invoer van bezoekers die in JavaScript terechtkomt of een formulierveld dat een waarde zonder codering terugtoont
    - Formulieren verstuurt de probe alleen met `--post` en alleen als `MAIL_MAILER=log` in `.env` staat, zodat er geen echte mail uitgaat. Met `--urls` test je alleen de pagina's van een ticket
    - De skill `nettt-code-quality-and-security` volgt nu elke waarde van een bezoeker tot de plek waar die getoond wordt en beoordeelt of de codering daar klopt. Draait de site lokaal, dan gebruikt de skill ook de probe (zonder formulieren te versturen). Belangrijk om te weten: Antlers codeert variabelen niet vanzelf. Alleen `get:`, `post:` en `old:` worden door Statamic gecodeerd, en ook dat is niet genoeg op een plek waar JavaScript staat
    - De skill `nettt-tickets-deliver` levert geen werk meer op waarvan het controlerapport geen onderdeel Beveiliging heeft. Zo'n ticket gaat eerst terug naar `nettt-tickets-review`
    - De skill `nettt-project-manager` ziet werk aan invoer van bezoekers (formulier, zoekveld, filter, route, upload) nu als risicovol. Dat werk krijgt dus altijd een aparte review, en bij elke taak hoort een test met kwaadaardige invoer
    - De skill `nettt-release` stopt voor de release als er een nieuw formulier, een nieuwe parameter, route, upload of recht in zit zonder test. De skill `nettt-launch-site` controleert na de livegang ook op foutpagina's met technische details, openbare bestanden en beveiligingsheaders
    - Elk project krijgt bij de volgende Boost-update het onderdeel "Security for every new feature" in `AGENTS.md` en `CLAUDE.md`: wat je controleert bij nieuwe invoer, uitvoer, een route, een query, een upload of een recht, en dat daar altijd een test met kwaadaardige invoer bij hoort

## 2026-11-30

- Skill `nettt-tickets-deliver` (voorheen `nettt-tickets-check`)
    - De skill heet nu `nettt-tickets-deliver` en doet alleen nog de oplevering: release, controle of alles live goed staat, tickets afsluiten met de uren die jij kiest en een conceptmail voor de klant. Het nakijken van het werk zit in de nieuwe skill `nettt-tickets-review`
    - Je kunt nu de openstaande controletickets van een klant opleveren, maar ook een of meer losse ticketnummers, bijvoorbeeld een gewoon ticket dat een collega heeft uitgevoerd
    - Voordat er iets live gaat, kijkt de skill of elk ticket is nagekeken: er moet een controlerapport zijn zonder openstaande beslissingen, of je geeft zelf aan dat het is nagekeken. Zo niet, dan vraagt de skill je eerst `nettt-tickets-review` te draaien. Vindt de laatste controle op de oorspronkelijke vraag van de klant iets wat de release tegenhoudt, dan gaat het ticket terug in plaats van dat de skill het zelf oplost
    - De mail aan de klant gaat uit van het stuk "Voor de klant" uit het controlerapport: wat er veranderd is, dat het live staat, waar het te vinden is en stap voor stap hoe het werkt als de klant er zelf mee aan de slag moet. De mail blijft altijd een concept
    - Werkt nu ook voor sites op vm05. De skill zoekt zelf uit op welke server een site draait. Op vm05 maakt hij het uploadpakket via `nettt-vm05-gitdeploy` en loodst hij je door de handmatige upload. Daarna controleert hij alleen openbare pagina's, rustig aan (hooguit een verzoek per seconde), zodat de firewall van vm05 niet blokkeert
- Oude skills verdwijnen nu vanzelf uit projecten. Een hernoemde of verwijderde skill bleef tot nu toe in de projecten staan, ook na een update. Bij `composer update nettt/nettt-tools` wordt de oude `nettt-tickets-check` nu opgeruimd, ook uit de mappen van Claude Code en Codex en uit `boost.json`
- Nettt Tools staat nu op GitHub (`github.com/Nettt/nettt-tools`) in plaats van op Bitbucket. Packagist kon de pakketversies niet meer van Bitbucket lezen, waardoor versie 1.80.0 niet via `composer update` binnenkwam. De oude Bitbucket-repository blijft voorlopig alleen-lezen bestaan, zodat bestaande projecten en deploys gewoon blijven werken. Projecten van klanten die op Bitbucket staan, merken hier niets van

## 2026-11-25

- Foutmeldingen naar Nettt Errors
    - Fouten die optreden tijdens het opslaan van een formulier met een bestand (bijvoorbeeld een afbeelding uploaden in Nova) kwamen nooit aan bij Nettt Errors. In het log stond alleen `Failed to serialize job of type [Nettt\NetttTools\Jobs\ReportErrorJob]`. Die fouten komen nu wel binnen. In plaats van het bestand zelf staan de naam, de grootte en het type van het bestand bij de foutmelding
    - Ook andere bijzondere gegevens in een verzoek of in de logcontext houden een foutmelding niet meer tegen. Lukt het versturen met alle gegevens toch niet, dan wordt de fout zonder de formuliergegevens verstuurd, en in het uiterste geval alleen de fout zelf. Er gaat dus geen foutmelding meer verloren
    - De extra logcontext van een project (gegevens die via Laravel `Context` aan een verzoek hangen) gaat nu ook echt mee met een foutmelding. Gevoelige velden zoals wachtwoorden en tokens worden daarin, net als bij formuliergegevens, afgeschermd

## 2026-11-23

- Nieuwe site op vm06 (`nettt:vm06-new-site`)
    - Werkt nu met GitHub naast Bitbucket. Het commando ziet aan de `origin`-remote van het project of de repository op GitHub of op Bitbucket staat. Het vraagt de repository met het juiste label (`GitHub repository` of `Bitbucket repository`), vult hem in als `eigenaar/naam` en maakt het Envoyer-project op die provider aan. Projecten op Bitbucket werken precies zoals voorheen
    - Met `--provider=github` of `--provider=bitbucket` kies je zelf, bijvoorbeeld als de remote nog naar de oude Bitbucket-repository wijst. Is er geen herkenbare remote, dan vraagt het commando welke provider het is (standaard GitHub)
    - Bij de controle of een project al in Envoyer staat, telt alleen een project op dezelfde provider mee. Zo wordt een oude Bitbucket-site met dezelfde naam niet per ongeluk hergebruikt voor een GitHub-repository
    - Push-to-deploy neemt de provider van het Envoyer-project over en werkt voor GitHub en Bitbucket op dezelfde manier. Voor GitHub moet Envoyer aan GitHub gekoppeld zijn (Account > Source Control) en toegang hebben tot de organisatie `Nettt`
    - Het commando wacht nu echt tot de eerste deploy in Envoyer klaar is. Het kijkt elke 10 seconden naar de status en laat die zien, maximaal 20 minuten. Pas daarna vraagt het of je de content wilt pushen. Voorheen liep de push al tijdens de deploy: de bestanden kwamen in `public/assets` van de site terecht en verdwenen zodra Envoyer de nieuwe release activeerde. Nu gaan ze naar `shared/public/assets`, waar ze blijven staan
    - Mislukt de eerste deploy, of is hij na 20 minuten nog niet klaar, dan stopt het commando zonder te pushen en zegt het wat er aan de hand is. Draai je hetzelfde commando opnieuw, dan start het na een mislukte deploy een nieuwe deploy en wacht het na een time-out verder op dezelfde deploy. Daarna volgt de push
    - Voor Laravel-sites geldt hetzelfde voor de database: die wordt pas na de eerste deploy (en dus na de migraties) gepusht
    - De vraag om te pushen noemt nu precies wat er gepusht wordt (Statamic: de assets, Laravel: database en `storage/app/public`)
    - De eerste deploy gebruikt de gekozen branch (ook `master`) in plaats van altijd `main`. Dat geldt ook voor de deploy na een domeinwissel (`nettt:vm06-change-domain`)
    - Push-to-deploy voor GitHub-projecten geeft geen onterechte foutmelding meer ("HTTP 404, Resource not found"). Het commando controleert nu in Envoyer of push-to-deploy aan staat. Bij Bitbucket verandert er niets
- nginx op vm06: `robots.txt` gaf op elke site een 404-status, ook als de site een robots.txt liet zien. Zoekmachines negeren zo'n bestand. Nieuwe sites krijgen nu de juiste nginx-instelling (ook voor `favicon.ico`). Bestaande sites herstel je met `php artisan nettt:vm06-repair-hostnames <site> --dry-run` en daarna zonder `--dry-run`. De skills `nettt-vm06-repair-hostnames` en `nettt-launch-site` leggen uit hoe je dit controleert
- De skill `nettt-tickets-check` werd door Laravel Boost overgeslagen, omdat de omschrijving bovenaan de skill een dubbele punt bevatte die niet tussen aanhalingstekens stond. Die omschrijving staat nu tussen aanhalingstekens, de tekst is gelijk gebleven. Een nieuwe test controleert bij elke skill of die kop geldig is, zodat dit niet meer ongemerkt kan gebeuren

## 2026-11-20

- AI-skills
    - Nieuwe skill `nettt-tickets-check`: neemt de openstaande controletickets van een klant met je door. De skill verzamelt de controletickets en de bijbehorende hoofdtickets, vraagt welke tickets mee gaan in de ronde (tickets waarover iets onduidelijk is blijven liggen) en laat het werk kritisch nakijken. Daarna legt hij je de beslissingen een voor een voor en houdt hij alles bij op een pagina die je live kunt volgen. Vervolgens bouwt hij de afgesproken fixes, legt hij het geheel naast de oorspronkelijke vraag van de klant, releaset hij en controleert hij of alles live goed staat. Tot slot sluit hij de tickets af met de uren die jij kiest en zet hij een conceptmail voor de klant klaar

## 2026-11-19

- Skill `nettt-mail`: in documentatiemails staat de regel `--- 🤖 AI gegenereerd ---` nu vetgedrukt vóór en na het door AI geschreven deel, zodat de klant precies ziet waar dat deel begint en eindigt

## 2026-11-18

- Skill `nettt-mail`: mails met documentatie of een langere uitleg hebben nu een vaste opbouw. Eerst een korte, persoonlijke inleiding van de afzender, dan een zin dat de uitleg door AI is geschreven, daarna de uitleg in eenvoudige taal met een screenshot bij elke stap, en als afsluiting van dat deel de regel `--- 🤖 AI gegenereerd ---`. De screenshots maakt de skill zelf. Zo kan de klant de uitleg volgen en is meteen duidelijk welk deel door AI is geschreven
- Skill `nettt-fix-writing-style`: laat de markering `--- 🤖 AI gegenereerd ---` in documentatiemails staan, de enige emoji die in een Nettt-mail mag
- Deployment: sleutelbestanden in `storage` (zoals de Passport-sleutels `oauth-private.key` en `oauth-public.key`) blijven na een deploy alleen leesbaar voor de eigenaar (600). Voorheen zette elke deploy ze op 664, waarna Passport ze weigerde en inloggen en elke MCP-aanroep een foutmelding gaven. Een handmatige `chmod 600` na een deploy is niet meer nodig

## 2026-11-12

- Skill `nettt-add-ticket`: elk ticket begint nu met de URL van de applicatie waar het over gaat. Heeft een klant meerdere applicaties (zoals een hoofdsite, een eventsite en een ledenportaal), dan kiest de skill de juiste uit de domeinen van de klant of vraagt hij welke het is
- AI-skills
    - Nieuwe skill `nettt-solve-ticket`: Sjeng, de AI-medewerker, lost een ticket zelfstandig op. Hij haalt live data op, lost het op en test het, merget naar `develop` en maakt een rapport als snippet. Daarna zet hij een controleticket in de algemene backlog, zodat een developer het werk nakijkt. Sjeng releaset nooit. De skill wordt gestart door het script van Sjeng op de Mac mini (`/nettt-solve-ticket <nummer>`)
- AI-skills: de skill `nettt-solve-ticket` is weer verwijderd. De werkinstructie van Sjeng staat nu in de Nettt MCP (`tickets-solve-ticket-instructions-tool`), zodat hij in elke repo en elke AI-tool werkt, ook in projecten zonder recente nettt-tools
- Skill `nettt-snippet`: afbeeldingen gaan nu als bestand via een eenmalige upload-URL naar een snippet, zodat ze niet meer beschadigd aankomen

## 2026-11-10

- Skill `nettt-mail`: screenshots komen nu via de echte bestanden als afbeelding in het concept, zodat een mail compleet is en afbeeldingen niet meer beschadigd raken

## 2026-11-05

- Deployment: een nieuwe release van nettt-tools breekt de deploys van live sites niet meer. De versiecontrole draaide ook in de Envoyer-hooks (`nettt:start --deploy` en `--optimize`), waardoor elke deploy mislukte zodra er een nieuwere nettt-tools uit was dan in het project stond. Lokaal blijft de controle gewoon staan
- Domein wijzigen (`nettt:vm06-change-domain`): de site werkt nu direct op het nieuwe domein. Na het verplaatsen zet het commando `APP_URL` op de server goed en bouwt het de caches van de live versie opnieuw op (config, routes, Stache en paginacache). Voorheen gaf de site een foutmelding of een lege pagina tot de volgende geslaagde deploy, omdat de caches nog naar de oude map wezen. Met `--force` en `--envoyer-key=` draait het commando zonder vragen, zodat een AI-agent het ook kan uitvoeren
- Envoyer: de status van een deploy is nu op te vragen, inclusief elke stap (`listDeployments` en `getDeployment`), zodat een AI-agent kan controleren of een release echt goed is gegaan
- vm06: scripts, lettertypes en SVG's van een site zijn nu ook vanaf een ander domein te laden (`Access-Control-Allow-Origin: *` op `/build/assets/`, fonts en SVG's). Daardoor blijft de site leesbaar als iemand hem via Google Translate opent; tot nu toe bleef de inhoud daar leeg. Nieuwe sites krijgen dit vanzelf, bestaande sites met `php artisan nettt:vm06-repair-hostnames --all` (eerst `--dry-run`)
- vm06: heeft een site al een eigen instelling voor de build-bestanden (zoals een lange cachetijd), dan komt de header voor andere domeinen nu in die instelling. Voorheen keurde nginx de nieuwe configuratie af en bleef de oude staan
- AI-skills
    - Nieuwe skill `nettt-launch-site`: zet een site van het testdomein (`*.n3ttt.nl`) live op het domein van de klant en doet de eindcontrole. De skill werkt eerst het hele project bij (`nettt-prepare`) en controleert of een release via Envoyer goed doorkomt. Daarna controleert hij de DNS, ruimt de content op (links naar het testdomein, voorbeeld-redirects van de starter, "under construction"), wisselt het domein met www, redirect en https, zet de volledige paginacache aan met formulierpagina's uitgesloten, koppelt Pirsch en controleert daarna redirects, SSL, sitemap, robots.txt, paginacache, formulieren, Google Translate en de redirects van oude URL's
    - Skill `nettt-launch-site` zet de site bij de livegang ook in Oh Dear (uptime, SSL, snelheid, kapotte links, sitemap, DNS en domein). Bestaat er al een monitor voor de oude site of het testdomein, dan krijgt die het nieuwe adres in plaats van een tweede monitor

## 2026-11-03

- Toegankelijkheid-skill: de Blade-voorbeelden in `nettt-wcag21-aa` worden bij een update niet meer als echte pagina uitgevoerd. Daardoor veranderde `.agents/skills/nettt-wcag21-aa/examples/blade/layout-snippet.md` (en de `.claude`-kopie) bij elke release en kwam er steeds een losse commit bij. De voorbeelden staan nu als `.blade.php.stub` in de skill en blijven bij elke update gelijk

## 2026-10-29

- Deployment: bij een nieuwe site op vm06 wordt de repository nu zonder `.git` aan Envoyer doorgegeven. Daardoor kan Envoyer de koppeling met Bitbucket aanmaken en wordt de site weer automatisch bijgewerkt zodra er code wordt gepusht
- Mail-skill: het Nettt-logo in de handtekening wordt niet meer los aan een concept toegevoegd, maar gaat via de MCP direct mee bij het aanmaken. Daardoor kan het logo niet meer wegvallen als de mail in Outlook al openstond
- Cookiemelding-skill: statistiek (Google Analytics) start nu pas als de bezoeker daar toestemming voor geeft. Tot nu toe stond statistiek in het Nederlands standaard aan, ook als een bezoeker op "Weigeren" klikte, en stond in de melding dat anonieme statistieken onder noodzakelijke cookies vallen. Dat klopt niet zodra Google Analytics aan Google Ads gekoppeld is. Bestaande projecten krijgen dit niet vanzelf: zet daar `analytics_storage` in de standaardinstellingen voor `*` op `denied` en haal de zin over anonieme statistieken uit de teksten

## 2026-10-27

- AI-skills
    - Nieuwe skill `nettt-test-development`: loopt een website in de lokale ontwikkelomgeving (`.test`) helemaal na voordat de klant meekijkt. De skill vergelijkt de site met het plan van aanpak en het ontwerp, controleert techniek, toegankelijkheid (WCAG 2.2 AA), documentatie en vindbaarheid, en maakt screenshots per schermbreedte. Daarna zet hij tijdelijk de volledige paginacache aan, zoals op een live site, en controleert hij of formulieren en scripts blijven werken en of elke pagina met een formulier in "Uitsluiten uit cache" staat. Fouten die vaak pas bij de livegang opvallen, komen zo al tijdens de ontwikkeling boven. Voor staging en live komt een aparte skill

## 2026-10-22

- Deployment: na een deploy op vm06 geeft een Statamic-site geen foutmeldingen meer over ontbrekende menu's of pagina's. De caches worden nu klaargezet voordat de nieuwe versie live gaat in plaats van erna, en het opwarmen krijgt standaard 15 minuten (in te stellen met `NETTT_DEPLOY_ARTISAN_TIMEOUT`) in plaats van één minuut
- Deployment: elke versie van een Statamic-site op vm06 krijgt nu een eigen Stache, zodat er direct na het live gaan geen foutmeldingen meer komen over ontbrekende menu's of pagina's. Uit te zetten met `NETTT_PER_RELEASE_STACHE=false`

## 2026-10-19

- Deployment: de automatische controles na een deploy breken de deploy niet meer af als ze langer dan een minuut duren. Ze krijgen standaard 15 minuten (in te stellen met `NETTT_DEPLOY_TESTS_TIMEOUT`) en geven bij een time-out alleen een waarschuwing

## 2026-10-15

- AI-skills
    - Skill `nettt-mail` gelijkgetrokken met de versie in de Obsidian-vault: de mail gaat uit namens de juiste collega (Marc, Cas, Kevin of Chantal), het concept komt in de mailbox van die persoon en de handtekening krijgt altijd het Nettt-logo
    - Skill `nettt-project-manager` werkt sneller: niet meer elke taak wordt door de andere AI gecontroleerd, alleen taken met risico (zoals database, betalingen of deployment). Bouwers testen alleen hun eigen onderdeel, de volledige test draait één keer bij de release, en vóór een release komt er alleen een snelle second opinion bij essentiële onderdelen of twijfel

## 2026-10-09

- AI-skills
    - Nieuwe skill `nettt-mail`: stelt een mail aan een klant op in de vaste Nettt-opmaak en in simpele taal zonder vakjargon, haalt de tekst door de schrijfstijl-skill en zet hem als concept in Outlook. De skill verstuurt nooit zelf
    - Skill `nettt-project-manager` start agents voortaan binnen het eigen project in Solo in plaats van voor elke worktree een nieuw project aan te maken, legt taken vast als todo's via `nettt-add-todo` en bewaart de voortgang en het logboek in de map `prompts` van het project

## 2026-10-08

- AI-skills
    - Skill `nettt-documentation` vernieuwd: zet klantdocumentatie op in de CMS van een project, met vaste hoofdstukken, manifest, automatische screenshots, een documentatiepagina in de CMS en een pagina "Wat is er nieuw", plus voorbeeldimplementaties voor Statamic, Nova en Filament
    - Elk project krijgt via de AI-richtlijnen de regel dat de klantdocumentatie altijd moet kloppen met de website

## 2026-10-07

- AI-skills
    - Nieuwe skill `nettt-project-manager`: een projectmanager in Solo die taken verdeelt over Claude Code en Codex, elkaars werk laat controleren, samenvoegt in develop en een release voorbereidt
    - Nieuwe skill `nettt-add-ticket`: maakt in één keer een compleet ticket aan in het ticketsysteem, met urenschatting en altijd na bevestiging
    - Alle Nettt-skills geven voortaan aan dat een fout in een skill of tool in het nettt-tools-pakket wordt opgelost en niet in een los project, omdat alle projecten dezelfde skills gebruiken

## 2026-10-04

- Deployments installeren de frontend-pakketten met `npm ci` als het project een `package-lock.json` heeft, zodat op de server precies dezelfde versies draaien als lokaal getest; zonder lockfile blijft `npm install` werken zoals voorheen
## 2026-09-28

- Fouten uit het Nova-beheer (acties en resources) komen nu ook in de Nettt-foutenmonitor terecht. Nova zet tijdens een beheerverzoek een eigen foutafhandelaar in, en de rapportage haakt voortaan op elke afhandelaar aan in plaats van alleen op de eerste

## 2026-09-24

- De skill `nettt-release` draait voortaan de volledige kwaliteitscontrole van het project (`composer ci:check`, inclusief browsertests) en laat een release alleen door als alles groen is en er niets is overgeslagen

## 2026-09-17

- vm06-sites
    - Sites op vm06 zijn voortaan altijd alleen via https en het juiste adres bereikbaar: een hoofddomein draait op www (craithlab.com stuurt door naar www.craithlab.com), subdomeinen krijgen nooit www en http gaat altijd naar https
    - `nettt:vm06-new-site` en `nettt:vm06-change-domain` bepalen de hostnames zelf en krijgen de optie `--alias` voor extra hostnames op dezelfde site, zoals store.craithlab.com en qr.craithlab.com
    - Bij een domeinwissel blijft maatwerk in de nginx-config behouden en wordt de DNS van alle hostnames gecontroleerd
    - Nieuw commando `nettt:vm06-repair-hostnames` om bestaande sites te controleren en te herstellen, met dry-run, backup, automatische rollback en een live controle achteraf
    - De nginx-template staat nu in het pakket in plaats van alleen op de server
    - De vm06-scripts `addsite.sh`, `change-domain.sh` en `removesite.sh` zijn aangepast en `replace-nginx-conf.sh` is nieuw: draai na het updaten `php artisan nettt:vm06-publish-scripts`
    - De live controle na het herstellen van een site wacht nu even tot nginx volledig herladen is, zodat er geen onterechte foutmelding meer verschijnt
    - Het herstelcommando behoudt extra hostnames zoals ze nu werken (alias of doorverwijzing) en meldt een foutpagina of under-construction-pagina van de site zelf niet meer als mislukte controle
- AI-skills
    - De skills `nettt-vm06-new-site` en `nettt-vm06-change-domain` zijn terug, met de hostname-regels
    - Nieuwe skill `nettt-vm06-repair-hostnames`
    - De skill `nettt-release` controleert bij vm06-projecten of het hoofddomein netjes naar www doorstuurt

## 2026-09-14

- De skill `nettt-offer` wordt niet meer meegeleverd; offertes maken we alleen nog met de skill in de Obsidian-vault

## 2026-09-08

- Deployments wachten langer op npm-installatie en stoppen duidelijk bij een fout, zodat grotere front-end builds niet onnodig afbreken

## 2026-09-04

- Nieuwe skill `nettt-snippet` om een op zichzelf staande pagina (rapport, dashboard, uitleg) in de Nettt-huisstijl te maken en te publiceren op een eigen, niet te raden URL, in te sluiten via een iframe op de site van een klant

## 2026-07-07

- Nieuwe skill `nettt-prepare` die een lokale ontwikkelomgeving in één keer klaarzet: laatste code en content via git ophalen, Composer bijwerken, migraties draaien waar van toepassing (Nova/Filament), de front-end bouwen en de database, flat-file content en assets van productie (vm05/vm06) naar lokaal halen

## 2026-07-02

- Foutrapportage
    - Foutmeldingen sturen nu de uitgerolde git-versie (commit en branch) mee, zodat te zien is of een fout van vóór of ná een deploy komt
    - Bij fouten in achtergrondtaken en terminalcommando's wordt nu meegestuurd welke taak of welk commando draaide, wat het reproduceren veel makkelijker maakt
    - De http-statuscode en de versie van nettt-tools reizen nu mee met elke melding
- De skill `nettt-fix-errors` gebruikt nu de gebundelde weergave van de errorserver, controleert eerst of een probleem al eerder is opgelost en legt bij het oplossen automatisch een notitie vast met oorzaak en fix (de kennisbank)

## 2026-06-29

- Probleem opgelost waarbij bij het wijzigen van een domeinnaam de serverinstellingen in Envoyer (waaronder het composer-pad) konden worden teruggezet naar standaardwaarden; alle bestaande instellingen blijven nu behouden en het composer-pad wordt zowel bij installatie als bij wijzigingen correct gezet

## 2026-06-26

- AI-skills
    - Nieuwe skill `nettt-code-quality-and-security` die een Laravel- of Statamic-project volledig read-only doorlicht op beveiligingsproblemen, bugs, dead code en verbeterpunten, de complete quality gate als basismeting draait en alle bevindingen bundelt in één Nederlands beoordelingsrapport met exacte vindplaatsen
    - Nieuwe skill `nettt-grill-me` die een ruw plan of ontwerp vóór de bouw kritisch uitvraagt, vraag voor vraag, om tot het sterkst mogelijke plan te komen

## 2026-06-23

- Sync
    - Nieuw direct commando `nettt:pull` dat content, bestanden en/of database in één keer van productie naar lokaal haalt, zonder interactief menu of bevestigingsvragen — werkt daardoor ook vanuit scripts, skills en non-TTY-shells. Zonder argument (`nettt:pull all`) wordt automatisch de juiste set voor het projecttype opgehaald (Laravel: database + bestanden, Statamic: flat-file content + bestanden); met `nettt:pull database|content|files` kun je het beperken tot één onderdeel
    - De skill `nettt-sync-to-local` gebruikt nu dit directe `nettt:pull`-commando in plaats van het interactieve `nettt:start`-menu, zodat de volledige sync end-to-end zonder handmatige prompts verloopt

## 2026-06-19

- AI-skills
    - Nieuwe skill `nettt-xd-to-md` die uit een Adobe XD developer-link automatisch een compleet stijldocument genereert: typografie in rem (1rem = 16px, met afronding naar even px), HEX-kleurenpalet, border-radius, schaduwen, spacing/grid, lettertype-licenties, een blok-inventarisatie tegen de statamicstarter en Tailwind v4-advies (Nettt `ttt-` kleurconventie); alle bronassets (artboards, thumbnails en afbeeldingen, met beschrijvende namen) worden lokaal gearchiveerd

## 2026-06-17

- AI-skills
    - De release-skill (`nettt-release`) controleert nu vóór elke release verplicht of alle dependencies bijgewerkt zijn, de build slaagt en alle tests groen zijn; faalt een van deze controles, dan wordt er niets naar productie gezet
    - De vm05-deploy-skill (`nettt-vm05-gitdeploy`) bouwt de frontend nu lokaal en neemt de gecompileerde assets automatisch mee in de deploy-bundel, zodat sites op vm05 niet afhankelijk zijn van de npm-versie op de server
    - Nieuwe skill `nettt-sync-to-local` die een project lokaal volledig gelijktrekt met productie: openstaand werk wordt gecommit, alle dependencies bijgewerkt en gebouwd, en de productiedata (database/content, optioneel de bestanden) opgehaald naar de lokale omgeving

## 2026-06-02

- AI-skills
    - Nieuwe skill `nettt-fix-writing-style` toegevoegd die Nederlandse (en Limburgse) tekst naar de Nettt-huisstijl herschrijft en de typische AI-schrijfstijl eruit filtert (em-dashes, curly quotes, emoji, AI-frasen en robotachtig ritme); te gebruiken bij het schrijven of redigeren van notities, mails, offertes en klantcommunicatie

## 2026-06-01

- Foutrapportage
    - Fatale fouten die het PHP-proces afbreken (zoals geheugenuitputting bij het verwerken van te grote afbeeldingen) worden nu wél naar de Nettt errors-service gestuurd; voorheen werden ze alleen lokaal gelogd omdat de melding pas ná de response werd verstuurd en die fase bij een fatale fout nooit werd bereikt — een shutdown-handler vangt deze situatie nu op en verstuurt de melding direct
    - Mislukte of niet-2xx antwoorden van de errors-service worden nu als fout gelogd in plaats van stilzwijgend te verdwijnen, en een tijdelijke verbindingsfout wordt automatisch één keer opnieuw geprobeerd
    - Dezelfde fout binnen één request wordt nog maar één keer verstuurd (deduplicatie), zodat de errors-service niet wordt overspoeld
    - Nieuwe optionele instelling `NETTT_ERROR_REPORTER_FATAL_HANDLER` (standaard aan) om de afhandeling van fatale fouten aan/uit te zetten
    - Nieuwe optionele instelling `NETTT_ERROR_REPORTER_HTTP_EXCEPTIONS` (standaard **uit**) om ook server-side HTTP-fouten (5xx) en `413 Payload Too Large` te rapporteren; bewust uit omdat het inschakelen ervoor zorgt dat Laravel álle 4xx-fouten (zoals 404/405) naar de projectlog gaat schrijven
    - De afhandeling raakt de applicatie nooit: elke rapportagestap is afgeschermd zodat een trage of onbereikbare errors-service de request of de shutdown niet kan breken, en de `memory_limit` wordt bij geheugenuitputting alleen omhoog bijgesteld, nooit onder de serverwaarde

## 2026-05-19

- AI-skills
    - Probleem opgelost waarbij `boost:install` faalde voor Claude Code, Codex en Gemini CLI omdat Laravel Boost de runtime-Blade-templates uit de `nettt-cookie-consent`-skill probeerde te renderen (eerst `Undefined variable $content`, daarna `View [layouts.app] not found`); de Blade-assets onder `nettt-cookie-consent/assets/` dragen nu de extensie `.blade.php.stub` zodat Boost ze ongemoeid laat, en de install-references kopiëren ze tijdens installatie naar de juiste `.blade.php`-naam in het doelproject — skills worden weer correct naar `.claude/skills/`, `.codex/skills/` en `.gemini/skills/` gesynchroniseerd
    - Nieuwe skill `nettt-fix-errors` toegevoegd die live errors van een project ophaalt uit de Nettt Errors MCP, ze omzet in todo's, een advies geeft welke makkelijk te fixen zijn, de gekozen fixes uitvoert met bijbehorende regressietests, en daarna voorstelt om de errors in de MCP af te ronden (resolved of gearchiveerd) en optioneel te committen of te releasen
    - De skills `nettt-add-todo`, `nettt-commit`, `nettt-offer` en `nettt-release` zijn samen met de overige bundled skills verplaatst naar `resources/boost/skills/` zodat ze in één keer meegaan met `nettt:install`
    - De skill `nettt-fix-errors` vraagt voortaan altijd om bevestiging van het live domein (met de projectmap als standaardsuggestie), zodat errors niet meer per ongeluk van een verkeerd project worden opgehaald
- vm06 site-scripts
    - Probleem opgelost waarbij `change-domain.sh` de cron-entry in de verkeerde crontab bijwerkte, waardoor de scheduler na een domeinwijziging stilviel of (erger) als root ging draaien en root-owned cachebestanden achterliet
    - `removesite.sh` ruimt nu de cron correct op bij gebruiker `nettt` in plaats van een zombie-entry te laten staan
    - `addsite.sh`, `change-domain.sh` en `removesite.sh` controleren nu vooraf of ze als root draaien en stoppen netjes als dat niet zo is, in plaats van halverwege te crashen
    - `create-db.sh` valideert de naam vooraf (alleen a-z, 0-9, underscore), stopt direct bij fouten en genereert sterkere wachtwoorden van 24 tekens
    - De scripts zijn verplaatst naar `resources/vm06/` en worden voortaan meegeleverd met de package, zodat ze in één keer naar vm06 gesynchroniseerd kunnen worden
    - Nieuw commando `nettt:vm06-publish-scripts` upload alle vier de scripts naar `/home/nettt/` op vm06 en zet meteen de juiste eigenaar (`nettt:nettt`) en rechten (`755`); ondersteunt `--dry-run` voor een voorvertoning

## 2026-05-12

- Deploy bundel (vm05)
    - AI-, editor- en tooling-bestanden (zoals `.ai/`, `.claude/`, `.gemini/`, `.cursor/`, `.idea/`, `.vscode/`, `prompts/`, `tests/`, `CLAUDE.md`, `GEMINI.md`, `AGENTS.md`, `boost.json`, `.mcp.json` en `repomix.*`) worden voortaan automatisch uitgesloten van de deploy-bundel, zodat ze niet per ongeluk naar productie worden geüpload — ook als ze in git zijn gecommit
    - Markdown-documentatie in subdirectories (zoals `documentation/`) en root-bestanden zoals `changelog.md` blijven gewoon meegaan
    - Probleem opgelost waarbij verborgen mappen (zoals `.ai/` of `.claude/`) van een vorige deploy-run bleven hangen in de `deploy/`-map; de map wordt nu volledig opgeschoond bij elke run
- Twee nieuwe AI-skills toegevoegd aan de package, die voortaan automatisch worden meegepubliceerd via `nettt:install`
  - `nettt-cookie-consent` installeert de Nettt cookie-consent popup in Statamic-, Laravel- of vanilla/static projecten, inclusief Google Consent Mode v2, per-locale juridische defaults (NL soepel, DE/FR strikt), Alpine.js event-systeem, per-taal cookies en NL/DE/EN/FR vertalingen
  - `nettt-wcag21-aa` rolt beproefde WCAG 2.1 AA-toegankelijkheidstechnieken uit (contrast-toggle, bigger-font-toggle, skip-link, focus-styles, reduced-motion, ARIA-patronen) op basis van Alpine.js, plus een statische contrast-checker en een handmatige WCAG-checklist
- De commit- en release-workflows (`nettt-commit` en `nettt-release`) vragen niet langer of overige branches behouden moeten blijven; bestaande branches worden altijd ongemoeid gelaten zonder tussenkomst

## 2026-05-11

- Probleem opgelost waarbij deployments konden falen doordat de mappen `storage` en `bootstrap/cache` niet bestonden of geen schrijfrechten hadden; deze worden nu automatisch aangemaakt en op schrijfbare rechten gezet bij elke deployment

## 2026-05-01

- Bij `nettt:install` op een Statamic 6 project wordt de Statamic MCP nu automatisch geïnstalleerd of bijgewerkt naar versie 2 (stabiele release, geen beta), zodat AI-tools zoals Claude meteen volledige Statamic 6 ondersteuning hebben
  - Detecteert of `statamic/cms` versie 6 of hoger is en zorgt dat `cboxdk/statamic-mcp` versie 2 als gewone (niet-dev) dependency aanwezig is
  - Na installatie worden de interactieve setup-prompts van `php artisan mcp:statamic:install` automatisch doorlopen, vergelijkbaar met `boost:install`
  - Bestaande pre-release versies (alpha/beta/rc) of versies onder 2 worden automatisch geüpgraded
- `nettt:install`, `nettt:start` en `nettt:update` controleren voor het uitvoeren of de geïnstalleerde versie van `nettt/nettt-tools` overeenkomt met de laatste versie op Packagist; bij een verouderde versie stopt het commando met een duidelijke melding en de instructie om eerst `composer update nettt/nettt-tools` te draaien
  - Het resultaat van Packagist wordt maximaal een uur gecached zodat de check geen merkbare vertraging oplevert; bij geen netwerk of een dev-versie van het pakket wordt de check overgeslagen in plaats van te blokkeren
  - Alle drie de commando's accepteren een `--skip-version-check`-flag voor noodgevallen
- vm06 site-beheer (nieuwe site aanmaken en domein wijzigen) is nu rechtstreeks beschikbaar in het lokale `nettt:start`-menu, zodat je deze acties op een vertrouwde plek kunt starten zonder eerst een AI-skill aan te roepen
  - De Claude-skills `nettt-vm06-new-site` en `nettt-vm06-change-domain` zijn verwijderd; de Artisan-commando's (`nettt:vm06-new-site` en `nettt:vm06-change-domain`) blijven bestaan en worden voortaan via het menu of direct op de command line aangeroepen
- vm06 launches zijn nu hervatbaar als er onderweg iets misgaat, zodat je niet meer met een halve setup blijft zitten
  - Voortgang wordt lokaal opgeslagen in `.nettt-vm06-state.json` (en `.nettt-vm06-domain-change-state.json`); na een crash hervat een tweede run vanaf de laatst geslaagde stap in plaats van te falen op "directory bestaat al"
  - Database-credentials uit `create-db.sh` worden tijdelijk in datzelfde state-bestand bewaard zodat de Envoyer-configuratie ze ook na een crash nog beschikbaar heeft; bij volledig succes wordt het state-bestand automatisch verwijderd
  - SSH-verbindingen draaien nu met `BatchMode=yes` plus expliciete connect- en keep-alive-timeouts, zodat een ontbrekende SSH-key direct als fout zichtbaar wordt in plaats van met een wachtwoord-prompt die na tien seconden timeout
  - Envoyer-projecten en -servers krijgen hun id direct na aanmaken in de state, zodat een resume bestaande resources hergebruikt en geen dubbele aanmaakt
  - Server-connectie in Envoyer wordt nu in een poll-loop tot ~30 seconden geverifieerd (was eenmalige check na 3 seconden) zodat deployment-hooks niet naar een nog-niet-bereikbare server gepushed worden
  - PHP-versie is hardcoded op `php85` (geen prompt meer), en `push_to_deploy` wordt nu expliciet als source-flag op de Envoyer-side gezet bovenop de webhook-registratie
  - Beide vm06-commando's accepteren nu een `--force-reset`-flag voor het verwijderen van eventuele oude resume-state
- Probleem opgelost waarbij `push` faalde op net aangemaakte sites omdat ontbrekende remote-mappen zoals `shared/`, `shared/content` of `storage/form_data` rsync lieten crashen met "No such file or directory"; ontbrekende doelmappen worden nu automatisch aangemaakt op de server vóór de rsync start
- vm06 nieuwe-site flow ondersteunt nu meerdere sites op dezelfde git-repository, handig voor starter-templates
  - Bij een bestaande Envoyer-koppeling op dezelfde repo verschijnt nu een keuzemenu (nieuw project / hergebruiken / annuleren) in plaats van enkel hergebruiken-of-aborten
  - De `Bitbucket repository`-prompt wordt automatisch ingevuld met de origin-remote uit de lokale git-config, zodat je deze niet meer met de hand hoeft over te typen
- Probleem opgelost waarbij het aanmaken van een vm06 site crashte met "Undefined array key 'id'" zodra de eerste deployment werd gestart
  - De `Create database?`-vraag wordt nu altijd gesteld; voor Laravel-projecten staat de standaard op ja, voor Statamic op nee, in plaats van bij Laravel zonder vragen door te zetten
- Probleem opgelost waarbij de eerste deploy van een Statamic-site faalde met "Permission denied" bij het opwarmen van de stache; ontbrekende `storage/framework`-mappen worden nu vooraf aangemaakt en de hele `storage/`-tak krijgt schrijfrechten voor eigenaar en groep voordat `please stache:warm` draait
- Bij het aanmaken van een nieuwe vm06 site wordt de Envoyer monitor-URL automatisch op `https://<domein>` gezet; dit gebeurt in dezelfde stap als het aanmaken van het Envoyer-project, zodat er geen extra handeling nodig is
- vm06 domein wijzigen werkt nu volledig in één run en sluit niet langer af met een onafgemaakte staat
  - Voorafgaand aan de wijziging wordt op vm06 zelf gecontroleerd of het nieuwe domein via een A-record naar de server wijst (puur IPv4); klopt dat niet, dan stopt het script direct vóór er ook maar iets is aangepast met een duidelijke melding om eerst de DNS te wijzigen
  - De Envoyer-omgevingsvariabelen `APP_URL` en `REMOTE_SITE_FOLDER` worden tijdens de domein-wijziging automatisch bijgewerkt naar het nieuwe domein (vraagt om de Envoyer encryption key, default `test`); voorheen moest dit handmatig in Envoyer
  - Na een succesvolle wijziging wordt automatisch een nieuwe deploy gestart in Envoyer, zodat alle deploy- en optimize-hooks (inclusief Statamic stache warm) draaien op een vers release met de nieuwe `.env` erin

## 2026-04-30

- Database-synchronisatie en push/pull werken nu ook op servers zonder de Envoyer `shared/`-mapstructuur: het pad naar `.env` en gedeelde mappen wordt automatisch gedetecteerd, zodat sync ook werkt op eenvoudigere serverconfiguraties
- Probleem opgelost waarbij bij Statamic-projecten de map `storage/form_data` en `storage/forms` niet gevonden werden tijdens pull/push, doordat deze in de site-root staan en niet in de `shared`-map; daarnaast wordt `.env` nu altijd correct uit de site-root gelezen

## 2026-04-21

- Changelog-items in de `nettt-commit` skill kunnen nu gebundeld worden per onderwerp via geneste bullets, zodat wijzigingen op dezelfde pagina of module overzichtelijk bij elkaar staan in plaats van verspreid tussen andere onderwerpen
- `nettt-upgrade-to-statamic-6` skill dwingt nu expliciet af dat Laravel eerst naar versie 13 wordt opgewaardeerd via `nettt-upgrade-to-laravel-13` voordat de Statamic-upgrade kan starten
- Regel vastgelegd dat commit messages, branch names en PR-titels altijd in het Engels zijn; Nederlands blijft gereserveerd voor changelog-entries
- README aangevuld met de vereiste `ENVOYER_API_TOKEN` voor de vm06-commando's en met de optionele error-reporter environment variables, zodat nieuwe projecten meteen weten welke gegevens ingesteld moeten worden

## 2026-04-20

- Kritieke regressie opgelost waardoor bij een Laravel-deployment op vm06 alle bestanden in de Envoyer-gelinkte `storage/`-map konden worden verwijderd: `linkSharedPaths` wordt niet meer aangeroepen voor Laravel (conform de bewuste keuze van 6 maart), zodat Envoyer zelf de persistente storage beheert
- Veiligheidsslot toegevoegd aan shared path linking: als een pad via een symlink buiten de release resolvet (zoals een Envoyer linked folder), stopt het koppelen met een duidelijke foutmelding zonder iets te verwijderen
- Probleem opgelost waarbij commando's met bepaalde speciale tekens (zoals aanhalingstekens of dollartekens) niet correct werden uitgevoerd op de server tijdens synchronisatie of deployment

## 2026-04-18

- Optionele foutrapportage toegevoegd: bij inschakelen worden uncaught exceptions automatisch doorgestuurd naar de Nettt errors-service voor centrale monitoring, met automatische redactie van wachtwoorden en tokens
- Probleem opgelost waarbij het opstarten van de eerste deployment via Envoyer faalde met een interne foutmelding
- Probleem opgelost waarbij "Deploy When Code Is Pushed" niet automatisch werd ingeschakeld bij het aanmaken van een nieuw project
- Foutrapportage staat nu standaard aan voor productie en staging; lokale omgevingen versturen niets meer
- Bij foutrapportage worden alle database-queries van het request meegestuurd, zodat de volledige context van de fout direct zichtbaar is in het foutenoverzicht
- Foutrapportage kan nu ook op lokale omgevingen aangezet worden via `NETTT_ERROR_REPORTER_LOCAL_ENABLED=true`, handig om de koppeling met de errors-service te testen
- Database-queries in foutrapportages bevatten nu ook de volledige SQL met ingevulde waarden, zodat queries direct uit te voeren zijn zonder handmatig vraagtekens te vervangen

## 2026-04-15

- Commando's voor een nieuwe vm06-site en voor het wisselen van domein vereenvoudigd: je geeft nu direct het domein en de slug mee (bijvoorbeeld `nettt:vm06-new-site www.nettt.nl nettt`), zodat er geen verwarring meer ontstaat over welke waarden worden gebruikt
- Bijbehorende skills afgeslankt: ze roepen nu het artisan-commando aan in plaats van de hele flow in prose te herhalen, waardoor server- en Envoyer-acties altijd via dezelfde gecontroleerde code lopen
- Pull- en push-workflow vereenvoudigd: geen automatische backups meer, duidelijke vragen voor database en bestanden, en vooraf controleren of alles aanwezig is zodat fouten direct zichtbaar worden in plaats van halverwege het proces
- Voor push moet je nu expliciet "CONFIRM" in hoofdletters typen ter bevestiging, zodat productiegegevens niet per ongeluk overschreven kunnen worden
- Voor Statamic-sites wordt de databasevraag overgeslagen en wordt in plaats daarvan gevraagd of de flat-file content gesynchroniseerd moet worden
- Synchronisatie stopt nu direct met een duidelijke foutmelding als er iets misgaat, in plaats van stilletjes door te gaan

## 2026-04-13

- Skill `nettt-gitdeploy-vm05` hernoemd naar `nettt-vm05-gitdeploy` voor consistente naamgeving

## 2026-04-12

- --no-scripts toegevoegd aan runProcess om een oneindige lus te voorkomen

## 2026-04-10

- Package wordt nu automatisch geïnstalleerd na `composer require` — handmatig `nettt:install` draaien is niet meer nodig
- `nettt:update` werkt nu ook de Statamic MCP bij en herpubliceert skills automatisch bij elke `composer update`
- Storage symlink wordt nu direct na de public symlink aangemaakt, en ook alsnog tijdens de optimalisatiestap als dat nog niet is gebeurd
- Voortgang van synchronisatie en remote commando's is nu zichtbaar via expliciete output in plaats van spinners
- Public symlink wordt nu automatisch aangemaakt tijdens de optimalisatiestap van een deployment
- Volledige automatisering van het aanmaken van nieuwe sites op vm06 met Envoyer-koppeling via het nieuwe `nettt:vm06-new-site` command en bijbehorende skill
- Domeinnaam wijzigen van bestaande projecten op vm06 en in Envoyer via het nieuwe `nettt:vm06-change-domain` command en bijbehorende skill
- Envoyer API-integratie toegevoegd voor het automatisch aanmaken van projecten, servers, deployment hooks en environment-instellingen
- Timeouts voor database-synchronisatie en rsync verhoogd zodat ook grote projecten (6GB+) zonder problemen gesynchroniseerd kunnen worden
- Environment-instellingen voor Envoyer worden nu automatisch gegenereerd op basis van de lokale `.env`, aangepast voor productie

## 2026-04-08

- Opgelost: Bij een mislukte database-migratie tijdens deployment (bijvoorbeeld door onjuiste database-gegevens) stopt het proces nu direct met een duidelijke foutmelding, in plaats van door te lopen tot aan de optimalisatiestap
- Nieuwe skill `nettt-gitdeploy-vm05` toegevoegd waarmee alle wijzigingen sinds de laatste release verzameld worden in een `deploy/` map, klaar om via FTP naar de server te uploaden
- Verouderde `gitdeploy.sh` / `git-deploy.sh` scripts in de project root worden nu automatisch opgeruimd bij `nettt:install`, zowel voor Statamic- als Laravel-projecten
- `nettt-gitdeploy-vm05` skill controleert nu eerst op niet-gecommitte wijzigingen en commit deze automatisch voordat de deploy bundel wordt samengesteld
- Skills `nettt-add-todo` en `nettt-gitdeploy-vm05` vertaald naar het Engels voor consistente documentatie
- `frontend-design` skill toegevoegd aan de lijst met skills die vanuit externe bronnen worden bijgewerkt
- `agent-browser` skill bijgewerkt naar de nieuwste versie vanuit de upstream repository
- Verouderde `seo-audit` skill verwijderd

## 2026-04-07

- Nieuw: Documentatie-skill toegevoegd waarmee automatisch volledige projectdocumentatie gegenereerd wordt voor ontwikkelaars en klanten
- Verbeterd: Todo-skill controleert nu of de benodigde mappenstructuur (`prompts/todo`, `prompts/documentation`, `prompts/_finished`) aanwezig is en maakt deze indien nodig automatisch aan

## 2026-04-03

- Gitattributes toegevoegd zodat ontwikkelbestanden (tests, configuratie, changelog) niet meer meegeleverd worden bij installatie via Composer
- Ongebruikte bestanden opgeruimd (env-voorbeeld en Herd-configuratie)
- Agent-browser en Spatie PHP-skills bijgewerkt naar de nieuwste versie van de originele bronnen
- Spatie skill hernoemd naar spatie-laravel-php-standards (conform upstream)
- Documentatie toegevoegd voor het bijwerken van skills vanuit externe bronnen

## 2026-03-30

- Opgelost: Permissiefout bij het bouwen van assets (Vite) tijdens deployment op de server
- Opgelost: Foutmelding over ontbrekende boost-commando's op de productieomgeving
- Verbeterd: Bij het deployen van Laravel-applicaties worden nu gedeelde mappen gekoppeld en de storage-symlink aangemaakt
- Opgelost: Storage-symlink werkt nu correct bij deployments door te verwijzen via de current-map

## 2026-03-25

- Verbeterd: Output van composer en npm commando's is nu zichtbaar tijdens het updaten, inclusief foutmeldingen en interactieve vragen
- Verbeterd: Output van Laravel Boost update is nu ook zichtbaar in plaats van verborgen achter een spinner

## 2026-03-24

- Labels verwijderd uit changelog-entries in de commit skill
- Todo skill vereenvoudigd: Asana-integratie verwijderd, todo's worden nu direct als gestructureerd plan opgeslagen

## 2026-03-18

- Nieuw: Ondersteuning voor Laravel 13 toegevoegd

## 2026-03-06

- Nieuw: Polyscope configuratie toegevoegd voor lokale ontwikkeling met Herd
- Verbeterd: Bij Laravel projecten wordt de database nu als eerste gesynchroniseerd, daarna pas de bestanden
- Verbeterd: Database push bij Laravel projecten gebeurt nu automatisch zonder extra bevestiging
- Verbeterd: Timeout voor bestandsoverdracht verhoogd van 10 naar 20 minuten
- Fix: Lokale database sync gebruikt nu de juiste verbindingsinstellingen (host, poort, gebruiker) uit de Laravel configuratie
- Fix: Database dump bestanden worden nu correct overgedragen via scp in plaats van rsync
- Fix: Databasenaam op de server wordt nu betrouwbaar uitgelezen uit het .env bestand
- Fix: Laravel deployment maakt geen onnodige shared map meer aan voor storage (storage is al persistent tussen releases)

## 2026-03-05 (patch)

- Fix: Timeout verhoogd voor lokale backup bij sync (60s → 300s) om grote storage mappen te ondersteunen

## 2026-03-05

- Nieuw: Content en database pushen naar productie werkt nu ook voor Laravel projecten (was alleen Statamic)
- Nieuw: Database synchronisatie (pull en push) via mysqldump/mysql voor self-hosted projecten
- Nieuw: Gedeelde mappen (storage/app/public) worden nu automatisch gekoppeld bij Laravel deployments
- Verwijderd: Laravel Cloud ondersteuning verwijderd (alleen self-hosted via vm06)
- Opgeschoond: Code vereenvoudigd en dubbele code verwijderd na review

## 2026-02-26

- Nieuw: `nettt:test-mail` commando toegevoegd om de mailconfiguratie te testen door een testmail te versturen

## 2026-02-25

- Nieuw: Todo skill toegevoegd waarmee AI-agents een gestructureerd plan met subtaken kan maken voor projecten
- Verbeterd: Package kan nu ook geïnstalleerd worden in Laravel 11 projecten (naast Laravel 12)

## 2026-02-20

- Verbeterd: Verwijderen van legacy bestanden tijdens installatie werkt nu alleen voor Statamic projecten (voor Laravel wordt dit later toegevoegd)
- Verbeterd: Package kan nu direct via composer geïnstalleerd worden zonder handmatig een VCS repository toe te voegen
- Verbeterd: Boost wordt nu altijd als laatste stap uitgevoerd tijdens installatie, zonder spinner zodat configuratie interactief ingesteld kan worden
- Verbeterd: Dubbele boost:update overgeslagen als deze al via composer hook wordt uitgevoerd
- Opgeschoond: Codebase vereenvoudigd en dubbele code verwijderd
- Verbeterd: Documentatie volledig bijgewerkt en CLAUDE.md toegevoegd voor AI-agents
- Opgeschoond: Oude prompts, ongebruikte scripts en verouderde skills verwijderd
- Verbeterd: Upgrade skills hernoemd naar duidelijkere namen (nettt-upgrade-to-laravel-12, nettt-upgrade-to-statamic-6)

## 2026-02-19

- Fix: Standaard gedeelde paden (zoals public/assets) worden nu altijd meegenomen bij deployment, ook als de config niet up-to-date is

## 2026-02-12

- Nieuw: `resources/users` map wordt nu ook gedeeld tussen releases bij deployment van Statamic projecten
- Fix: Naam en metadata-indeling van de PHP guidelines skill gecorrigeerd

## 2026-02-10

- Nieuw: PHP & Laravel coding guidelines (gebaseerd op Spatie) toegevoegd als AI skill met referentiedocumentatie

## 2026-02-09

- Verbeterd: Statamic 6 upgrade skill uitgebreid met uitgebreide Vue 3 migratie-handleiding en component-overzicht

## 2026-02-06

- Verbeterd: Static cache warming weer ingeschakeld tijdens deployment voor Statamic projecten
- Nieuw: Stache cache wordt nu automatisch opgewarmd tijdens deployment
- Fix: Stache warming draait nu alleen voor Statamic projecten (gebruikt `php please` i.p.v. `php artisan`)

## 2026-02-05

- Nieuw: Lokale dependencies worden automatisch bijgewerkt (composer update, npm update, npm build) tijdens installatie
- Nieuw: Optionele installatie van Laravel Boost tijdens `nettt:install` voor AI-ondersteuning
- Nieuw: AI skills kunnen direct gepubliceerd worden als Laravel Boost niet geïnstalleerd wordt
- Nieuw: `nettt:start --install-skills` optie om AI skills te publiceren naar het project
- Nieuw: Dev optie in het lokale menu om snel te starten met ontwikkelen (composer update, npm update, npm run dev)
- Nieuw: Ondersteuning voor non-Laravel projecten met beperkt menu (alleen dev en skills opties)
- Verbeterd: Skills publiceren overschrijft alleen geselecteerde skills, andere skills blijven behouden
- Documentatie: Overzicht van alle beschikbare AI skills toegevoegd aan de README
- Nieuw: Nettt-offer skill voor het genereren van professionele offertes voor websites, webshops en maatwerk applicaties
- Nieuw: Statamic 6 upgrade skill met stapsgewijze handleiding en overzicht van alle breaking changes
- Verbeterd: Statamic installatie verwijdert nu ook deploy.sh in de root directory
- Verbeterd: Laravel Boost wordt nu automatisch geüpgraded naar versie 2+ als een oudere versie is geïnstalleerd
- Verbeterd: Na installatie van Laravel Boost wordt automatisch boost:install of boost:update uitgevoerd
- Verbeterd: Composer en npm updates verwijderd uit nettt:install (alleen beschikbaar via nettt:start dev optie)
- Verbeterd: boost:update wordt nu automatisch uitgevoerd bij nettt:start en nettt:install wanneer boost.json aanwezig is
- Verbeterd: Laravel Boost wordt nu altijd geïnstalleerd als versie 2 of hoger
- Verbeterd: boost:install wordt nu altijd uitgevoerd als laatste stap van nettt:install
- Nieuw: Statamic MCP wordt automatisch geïnstalleerd bij Statamic projecten met Laravel Boost
- Verbeterd: Statamic 6 upgrade skill gebruikt nu direct composer require voor de upgrade
- Nieuw: Release skill voor het maken van major, minor of bugfix releases met automatische versienummering
- Verwijderd: Ingebouwde release functionaliteit en nettt-offer skill (vervangen door externe Claude Code skills)
- Verbeterd: Dev optie voert nu npm run build uit in plaats van npm run dev
- Verbeterd: Menu label van dev optie aangepast naar "run build"
- Verbeterd: Release skill detecteert nu automatisch of versienummers met of zonder 'v' prefix worden gebruikt
- Verbeterd: Deployment script toont nu duidelijkere voortgangsmeldingen zonder spinners
- Verbeterd: Static cache warming tijdelijk uitgeschakeld tijdens deployment

## 2026-02-04

- Nieuw: Nettt-specifieke PHP coding guidelines als AI skill
- Opgeschoond: Ongebruikte skills verwijderd
- Verbeterd: Alle skill documentatie vertaald naar het Engels voor consistentie
- Nieuw: Nettt Tools package voor Laravel en Statamic projecten
- Nieuw: `nettt:start` commando met interactief menu voor deployment en synchronisatie
- Nieuw: Content en database synchroniseren van productie naar lokaal (met automatische backup)
- Nieuw: Content naar productie pushen voor Statamic projecten (met dubbele bevestiging en automatische backup)
- Nieuw: Releases aanmaken met automatische versienummering en git tags
- Nieuw: `nettt:install` commando als standaard eerste stap bij installatie
- Nieuw: `nettt:install` verwijdert nu ook oude deployment scripts voor Laravel projecten (deploy.sh, dev.sh, gitdeploy.sh)
- Nieuw: AI skills kunnen gepubliceerd worden naar projecten
- Nieuw: Ondersteuning voor Laravel Cloud als deployment target naast eigen servers
- Verbeterd: Statamic installatie verwijdert nu ook legacy scripts in de root directory (pullcontent.sh, pushcontent.sh, dev.sh)
