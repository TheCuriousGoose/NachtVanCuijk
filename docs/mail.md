# E-mail

De site verstuurt twee soorten mail:

- **De bevestiging van een inschrijving.** Die gaat meteen de deur uit, tijdens het inschrijven. Lukt dat niet, dan
  blijft de inschrijving bestaan en is in het panel te zien dat de mail niet verstuurd is. Daar kan hij opnieuw
  verstuurd worden.
- **Mailings** naar eerdere bezoekers, gemaakt in het panel. Die komen in een wachtrij in de database en worden rustig,
  een paar per minuut, op de achtergrond verstuurd.

## Instellen

Zet in `.env` op de server:

```ini
APP_URL=https://www.nachtvancuijk.nl

MAIL_MAILER=smtp
MAIL_HOST=smtp.voorbeeld.nl
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="info@denachtvancuijk.nl"
MAIL_FROM_NAME="Nacht van Cuijk"

# Optioneel: waar antwoorden heen gaan, als dat niet het afzenderadres is.
MAIL_REPLY_TO_ADDRESS=
MAIL_REPLY_TO_NAME=

# Optioneel: wie een mail krijgt bij een nieuw bericht van de contactpagina.
MAIL_CONTACT_ADDRESS=

# Aantal mailingmails per minuut en hoeveel seconden op de mailserver gewacht wordt.
MAIL_MAILINGS_PER_MINUTE=30
MAIL_TIMEOUT=15
```

- `APP_URL` moet het echte adres van de site zijn: het logo en de uitschrijflink in de mail worden ermee opgebouwd.
  Gebruik `https`; mailprogramma's tonen hun eigen uitschrijfknop alleen bij een beveiligde link.
- Poort 587 gebruikt STARTTLS. Vraagt de provider poort 465, zet dan ook `MAIL_SCHEME=smtps`.
- Kijk bij de mailprovider hoeveel mails per minuut en per dag mogen en stel `MAIL_MAILINGS_PER_MINUTE` daaronder in.
  Met 30 per minuut duurt een mailing aan 600 adressen ongeveer 20 minuten.
- Staat `MAIL_MAILER` op `log` of `array`, dan komt er nergens mail aan.
- Na een wijziging in `.env`: `php artisan config:clear` (of opnieuw `php artisan config:cache`).

Na het plaatsen van een nieuwe versie van de site eenmalig de nieuwe tabellen aanmaken:

```bash
php artisan migrate
```

Controleer daarna met de knop voor een testmail bij de instellingen in het panel of er mail aankomt.

## De planner (nodig voor mailings)

De server moet elke minuut `php artisan schedule:run` uitvoeren. Die start de verwerking van de wachtrij; een aparte,
altijd draaiende worker is niet nodig. Zonder deze taak blijven mailings op "bezig" staan en gaat er niets uit.
Het panel kan zien of de planner de afgelopen 5 minuten gedraaid heeft.

Laat de taak draaien onder dezelfde gebruiker als de website (of een gebruiker die in `storage` mag schrijven), anders
ziet de website niet dat de planner draait.

### Linux (cron)

`crontab -e` voor de gebruiker van de webserver (vaak `www-data`), met het juiste pad:

```cron
* * * * * cd /var/www/nachtvancuijk && php artisan schedule:run >> /dev/null 2>&1
```

### Windows (Taakplanner)

1. Open Taakplanner en kies **Taak maken**.
2. Algemeen: kies het account en vink **Uitvoeren ongeacht of gebruiker is aangemeld** aan.
3. Triggers: **Dagelijks**, met **Herhaal de taak elke 1 minuut** voor de duur van **Voor onbepaalde tijd**.
4. Acties: **Programma starten**
   - Programma: het volledige pad naar `php.exe`, bijvoorbeeld `C:\php\php.exe`
   - Argumenten: `artisan schedule:run`
   - Beginnen in: de map van de site, bijvoorbeeld `C:\inetpub\nachtvancuijk`
5. Instellingen: laat **Geen nieuw exemplaar starten** staan als de taak al draait.

Lokaal start `php artisan dev` de planner mee. Los kan ook: `php artisan schedule:work`.

## Zorgen dat mail niet als spam eindigt (SPF, DKIM, DMARC)

Dit zijn DNS-records op het domein van het afzenderadres (`denachtvancuijk.nl`). De precieze waarden krijg je van de
mailprovider.

- **SPF** zegt welke servers namens het domein mogen versturen. Een TXT-record op het domein, bijvoorbeeld
  `v=spf1 include:_spf.voorbeeld.nl -all`. Er mag maar een SPF-record zijn.
- **DKIM** ondertekent elke mail. Zet DKIM aan bij de provider en neem het record over. Controleer dat de handtekening
  ook de headers `List-Unsubscribe` en `List-Unsubscribe-Post` dekt, anders tonen grote mailproviders geen
  uitschrijfknop.
- **DMARC** zegt wat er moet gebeuren met mail die niet klopt. Begin met een TXT-record op `_dmarc` met
  `v=DMARC1; p=none; rua=mailto:info@denachtvancuijk.nl` en maak het strenger (`quarantine`) als de rapporten goed zijn.

`MAIL_FROM_ADDRESS` moet op hetzelfde domein zitten als deze records.

## Wat in het panel staat

Onder **Instellingen, Algemeen** kan de organisatie zelf de afzendernaam, het antwoordadres, het openbare e-mailadres
en de adressen voor contactberichten aanpassen. Wat daar is opgeslagen, gaat voor op `MAIL_FROM_NAME`,
`MAIL_REPLY_TO_ADDRESS` en `MAIL_CONTACT_ADDRESS`; zolang niemand iets aanpast, gelden de waarden uit `.env`.
Het afzenderadres (`MAIL_FROM_ADDRESS`) en alle wachtwoorden blijven in `.env`. Mails in de wachtrij gebruiken de
instellingen van het moment van versturen.

## Berichten van de contactpagina

Elk bericht wordt in de database bewaard en staat in het panel onder **Berichten**. Is er een adres ingevuld (bij
**Instellingen**, of anders `MAIL_CONTACT_ADDRESS`), dan gaat er ook een mail naartoe; **Beantwoorden** in het mailprogramma gaat dan rechtstreeks
naar de afzender (ook als `MAIL_REPLY_TO_ADDRESS` is ingevuld). Zet daarna in het panel het bericht op **beantwoord**,
dan ziet een collega dat het klaar is. Is het leeg, dan wordt er niets verstuurd. Lukt het
versturen niet, dan merkt de bezoeker daar niets van: het bericht staat in het panel en `storage/logs` noemt het
nummer van het bericht, zonder namen of adressen. Deze mail gaat direct weg en heeft de planner niet nodig.

## Mailings: wie krijgt wat

- Elk adres krijgt een mailing hooguit een keer, ook als het bij meerdere edities ingeschreven stond.
- Wie zich heeft uitgeschreven, krijgt geen mailings meer. Ook niet als diegene later het vinkje bij het inschrijven
  weer aanzet; verwijder in dat geval het adres uit de lijst met uitschrijvingen in het panel.
- De bevestiging van een inschrijving wordt ook na uitschrijven verstuurd.
- In onderwerp en tekst kun je `{voornaam}`, `{editie}`, `{datum}` en `{tijd}` gebruiken. De laatste drie horen bij de
  editie die op dat moment actief is.
- **Toestemming.** Van inschrijvingen van de oude site is niet bekend of die mensen mail willen. Alleen de doelgroep
  "met toestemming" is daar zeker van. Kies je alle eerdere bezoekers, dan is de organisatie er zelf verantwoordelijk
  voor dat dat volgens de AVG en de Telecommunicatiewet mag.

## Als er iets misgaat

- Een adres dat niet lukt, houdt de rest niet tegen. Het staat daarna als **mislukt** bij de mailing en kan opnieuw
  geprobeerd worden. De oorzaak staat in `storage/logs`.
- De site verstuurt liever een mail niet dan twee keer. Valt de server precies tijdens het versturen van een mail uit,
  dan komt dat adres na ongeveer 10 minuten op **mislukt** te staan met de melding dat de mail mogelijk wel is
  aangekomen. Opnieuw versturen is dan een keuze.
- **Pauzeren** stopt voor de eerstvolgende mail; **hervatten** gaat verder waar het was.
- Blijft een mailing op "bezig" staan: controleer de planner. Lokaal is met
  `php artisan queue:work database --queue=mailings --stop-when-empty` de wachtrij met de hand te verwerken.
