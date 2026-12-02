<?php
/**
 * TUNEDIK — Core Helper Functions
 */

// ═══════════════════════════════════════════════════════════════
// SETTINGS
// ═══════════════════════════════════════════════════════════════

/** In-memory cache so we hit the DB only once per request. */
function &settingsCache(): array
{
    static $cache = [];
    return $cache;
}

function getSetting(string $key, string $default = ''): string
{
    $cache = &settingsCache();

    if (empty($cache)) {
        $rows = getDB()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $r) {
            $cache[$r['setting_key']] = (string)$r['setting_value'];
        }
    }

    return $cache[$key] ?? $default;
}

function updateSetting(string $key, string $value): void
{
    $db  = getDB();
    $sql = 'INSERT INTO settings (setting_key, setting_value)
            VALUES (:k, :v)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)';
    $stmt = $db->prepare($sql);
    $stmt->execute([':k' => $key, ':v' => $value]);

    // Bust the cache
    $cache = &settingsCache();
    $cache[$key] = $value;
}

// ═══════════════════════════════════════════════════════════════
// WORLD COUNTRIES + STATES/PROVINCES WITH 3-LETTER CODES
// ═══════════════════════════════════════════════════════════════

function worldCountriesAndStates(): array
{
    return [
        'Nigeria' => [
            'Abia'=>'ABI','Adamawa'=>'ADA','Akwa Ibom'=>'AKW','Anambra'=>'ANA',
            'Bauchi'=>'BAU','Bayelsa'=>'BAY','Benue'=>'BEN','Borno'=>'BOR',
            'Cross River'=>'CRO','Delta'=>'DEL','Ebonyi'=>'EBO','Edo'=>'EDO',
            'Ekiti'=>'EKI','Enugu'=>'ENU','FCT (Abuja)'=>'FCT','Gombe'=>'GOM',
            'Imo'=>'IMO','Jigawa'=>'JIG','Kaduna'=>'KAD','Kano'=>'KAN',
            'Katsina'=>'KAT','Kebbi'=>'KEB','Kogi'=>'KOG','Kwara'=>'KWA',
            'Lagos'=>'LAG','Nasarawa'=>'NAS','Niger'=>'NGR','Ogun'=>'OGU',
            'Ondo'=>'OND','Osun'=>'OSU','Oyo'=>'OYO','Plateau'=>'PLA',
            'Rivers'=>'RIV','Sokoto'=>'SOK','Taraba'=>'TAR','Yobe'=>'YOB',
            'Zamfara'=>'ZAM',
        ],
        'Ghana' => [
            'Ashanti'=>'ASH','Brong-Ahafo'=>'BRO','Central'=>'CEN',
            'Eastern'=>'EAS','Greater Accra'=>'ACC','Northern'=>'NOR',
            'Upper East'=>'UPE','Upper West'=>'UPW','Volta'=>'VOL',
            'Western'=>'WES','Savannah'=>'SAV','Bono East'=>'BOE',
            'Ahafo'=>'AHA','North East'=>'NEA','Oti'=>'OTI',
            'Western North'=>'WEN',
        ],
        'Kenya' => [
            'Nairobi'=>'NAI','Mombasa'=>'MOM','Kisumu'=>'KIS','Nakuru'=>'NAK',
            'Eldoret'=>'ELD','Thika'=>'THI','Malindi'=>'MAL','Kitale'=>'KIT',
            'Garissa'=>'GAR','Kakamega'=>'KAK','Machakos'=>'MAC','Meru'=>'MER',
            'Nyeri'=>'NYE','Kisii'=>'KSI','Embu'=>'EMB','Kilifi'=>'KLF',
            'Lamu'=>'LAM','Wajir'=>'WAJ','Marsabit'=>'MRS','Isiolo'=>'ISI',
        ],
        'South Africa' => [
            'Gauteng'=>'GAU','Western Cape'=>'WCA','KwaZulu-Natal'=>'KZN',
            'Eastern Cape'=>'ECA','Limpopo'=>'LIM','Mpumalanga'=>'MPU',
            'North West'=>'NWE','Free State'=>'FRE','Northern Cape'=>'NCA',
        ],
        'Ethiopia' => [
            'Addis Ababa'=>'ADD','Oromia'=>'ORM','Amhara'=>'AMH',
            'Tigray'=>'TIG','Sidama'=>'SID','SNNPR'=>'SNN',
            'Afar'=>'AFA','Somali'=>'SOM','Benishangul-Gumuz'=>'BGU',
            'Gambela'=>'GAM','Harari'=>'HAR','Dire Dawa'=>'DDE',
        ],
        'Tanzania' => [
            'Dar es Salaam'=>'DAR','Mwanza'=>'MWA','Arusha'=>'ARU',
            'Dodoma'=>'DOD','Mbeya'=>'MBE','Tanga'=>'TAN','Zanzibar'=>'ZAN',
            'Morogoro'=>'MOR','Kigoma'=>'KIG','Tabora'=>'TAB',
        ],
        'Uganda' => [
            'Kampala'=>'KMP','Wakiso'=>'WAK','Mukono'=>'MUK','Gulu'=>'GUL',
            'Lira'=>'LIR','Mbarara'=>'MBA','Jinja'=>'JIN','Masaka'=>'MSK',
            'Mbale'=>'MBL','Arua'=>'ARU',
        ],
        'Rwanda' => [
            'Kigali'=>'KGL','Northern Province'=>'NOP','Southern Province'=>'SOP',
            'Eastern Province'=>'EAP','Western Province'=>'WEP',
        ],
        'Cameroon' => [
            'Centre'=>'CEN','Littoral'=>'LIT','West'=>'WES','South West'=>'SWE',
            'North West'=>'NWE','South'=>'SOU','East'=>'EAS','Adamawa'=>'ADA',
            'North'=>'NOR','Far North'=>'FNO',
        ],
        'Senegal' => [
            'Dakar'=>'DAK','Thiès'=>'THI','Saint-Louis'=>'STL','Diourbel'=>'DIO',
            'Louga'=>'LOU','Fatick'=>'FAT','Kaolack'=>'KAO','Kaffrine'=>'KAF',
            'Tambacounda'=>'TAM','Kédougou'=>'KED','Kolda'=>'KOL',
            'Ziguinchor'=>'ZIG','Sédhiou'=>'SED','Matam'=>'MAT',
        ],
        'Ivory Coast' => [
            'Abidjan'=>'ABJ','Bouaké'=>'BOA','Daloa'=>'DAL','Yamoussoukro'=>'YAM',
            'San-Pédro'=>'SAP','Korhogo'=>'KOR','Man'=>'MAN','Gagnoa'=>'GAG',
        ],
        'Egypt' => [
            'Cairo'=>'CAI','Alexandria'=>'ALE','Giza'=>'GIZ','Aswan'=>'ASW',
            'Luxor'=>'LUX','Port Said'=>'POR','Suez'=>'SUE','Mansoura'=>'MAN',
            'Tanta'=>'TAN','Ismailia'=>'ISM','Asyut'=>'ASY','Sohag'=>'SOH',
        ],
        'Morocco' => [
            'Casablanca'=>'CAS','Rabat'=>'RAB','Fez'=>'FEZ','Marrakech'=>'MAR',
            'Agadir'=>'AGA','Tangier'=>'TAN','Oujda'=>'OUJ','Kenitra'=>'KEN',
            'Meknes'=>'MEK','Tetouan'=>'TET',
        ],
        'United Kingdom' => [
            'England'=>'ENG','Scotland'=>'SCO','Wales'=>'WAL',
            'Northern Ireland'=>'NIR',
        ],
        'Germany' => [
            'Bavaria'=>'BAV','Berlin'=>'BER','Hamburg'=>'HAM',
            'Baden-Württemberg'=>'BAW','North Rhine-Westphalia'=>'NRW',
            'Hesse'=>'HES','Saxony'=>'SAX','Thuringia'=>'THU',
            'Brandenburg'=>'BRA','Bremen'=>'BRE','Lower Saxony'=>'LSA',
            'Mecklenburg-Vorpommern'=>'MVO','Rhineland-Palatinate'=>'RPA',
            'Saarland'=>'SAA','Saxony-Anhalt'=>'SAN','Schleswig-Holstein'=>'SHO',
        ],
        'France' => [
            'Île-de-France'=>'IDF','Auvergne-Rhône-Alpes'=>'ARA',
            'Nouvelle-Aquitaine'=>'NAQ','Occitanie'=>'OCC',
            'Hauts-de-France'=>'HDF','Grand Est'=>'GRE',
            'Provence-Alpes-Côte d\'Azur'=>'PAC','Pays de la Loire'=>'PDL',
            'Normandie'=>'NOR','Bretagne'=>'BRE','Bourgogne-Franche-Comté'=>'BFC',
            'Centre-Val de Loire'=>'CVL','Corsica'=>'COR',
        ],
        'Italy' => [
            'Lombardy'=>'LOM','Lazio'=>'LAZ','Campania'=>'CAM',
            'Sicily'=>'SIC','Veneto'=>'VEN','Piedmont'=>'PIE',
            'Emilia-Romagna'=>'EMR','Puglia'=>'PUG','Tuscany'=>'TUS',
            'Calabria'=>'CAL','Sardinia'=>'SAR','Liguria'=>'LIG',
        ],
        'Spain' => [
            'Madrid'=>'MAD','Catalonia'=>'CAT','Andalusia'=>'AND',
            'Valencia'=>'VAL','Galicia'=>'GAL','Basque Country'=>'PVA',
            'Castile and León'=>'CLE','Canary Islands'=>'CAN',
            'Castilla-La Mancha'=>'CLM','Murcia'=>'MUR','Aragon'=>'ARA',
        ],
        'Netherlands' => [
            'North Holland'=>'NOH','South Holland'=>'SOH','Utrecht'=>'UTR',
            'Gelderland'=>'GEL','North Brabant'=>'NOB','Overijssel'=>'OVE',
            'Groningen'=>'GRO','Friesland'=>'FRI','Drenthe'=>'DRE',
            'Flevoland'=>'FLE','Zeeland'=>'ZEE','Limburg'=>'LIM',
        ],
        'Sweden' => [
            'Stockholm'=>'STO','Västra Götaland'=>'VGO','Skåne'=>'SKA',
            'Östergötland'=>'OGO','Uppsala'=>'UPP','Dalarna'=>'DAL',
            'Halland'=>'HAL','Örebro'=>'ORE','Norrbotten'=>'NOR',
        ],
        'Norway' => [
            'Oslo'=>'OSL','Viken'=>'VIK','Vestland'=>'VES','Trøndelag'=>'TRO',
            'Innlandet'=>'INN','Agder'=>'AGD','Rogaland'=>'ROG',
            'Møre og Romsdal'=>'MOR','Nordland'=>'NOD','Troms'=>'TRO',
        ],
        'Ireland' => [
            'Dublin'=>'DUB','Cork'=>'COR','Galway'=>'GAL','Limerick'=>'LIM',
            'Waterford'=>'WAT','Kilkenny'=>'KIL','Wexford'=>'WEX',
            'Clare'=>'CLA','Kerry'=>'KER','Mayo'=>'MAY',
        ],
        'Belgium' => [
            'Brussels'=>'BRU','Flanders'=>'FLA','Wallonia'=>'WAL',
            'Antwerp'=>'ANT','Ghent'=>'GHE','Liège'=>'LIE',
        ],
        'Portugal' => [
            'Lisbon'=>'LIS','Porto'=>'POR','Braga'=>'BRA','Coimbra'=>'COI',
            'Aveiro'=>'AVE','Setúbal'=>'SET','Faro'=>'FAR','Évora'=>'EVO',
        ],
        'United States' => [
            'Alabama'=>'ALA','Alaska'=>'ALK','Arizona'=>'ARZ','Arkansas'=>'ARK',
            'California'=>'CAL','Colorado'=>'COL','Connecticut'=>'CON',
            'Delaware'=>'DEL','Florida'=>'FLO','Georgia'=>'GEO',
            'Hawaii'=>'HAW','Idaho'=>'IDA','Illinois'=>'ILL','Indiana'=>'IND',
            'Iowa'=>'IOW','Kansas'=>'KAN','Kentucky'=>'KEN','Louisiana'=>'LOU',
            'Maine'=>'MAI','Maryland'=>'MRY','Massachusetts'=>'MAS',
            'Michigan'=>'MIC','Minnesota'=>'MIN','Mississippi'=>'MIS',
            'Missouri'=>'MSO','Montana'=>'MON','Nebraska'=>'NEB','Nevada'=>'NEV',
            'New Hampshire'=>'NHM','New Jersey'=>'NJR','New Mexico'=>'NMX',
            'New York'=>'NYK','North Carolina'=>'NCA','North Dakota'=>'NDA',
            'Ohio'=>'OHI','Oklahoma'=>'OKL','Oregon'=>'ORE',
            'Pennsylvania'=>'PEN','Rhode Island'=>'RHO','South Carolina'=>'SCA',
            'South Dakota'=>'SDA','Tennessee'=>'TEN','Texas'=>'TEX',
            'Utah'=>'UTA','Vermont'=>'VER','Virginia'=>'VIR',
            'Washington'=>'WAS','West Virginia'=>'WVA','Wisconsin'=>'WIS',
            'Wyoming'=>'WYO','Washington D.C.'=>'DCO',
        ],
        'Canada' => [
            'Ontario'=>'ONT','Quebec'=>'QUE','British Columbia'=>'BCO',
            'Alberta'=>'ALB','Manitoba'=>'MAN','Saskatchewan'=>'SAS',
            'Nova Scotia'=>'NVS','New Brunswick'=>'NBK',
            'Newfoundland and Labrador'=>'NFL','Prince Edward Island'=>'PEI',
            'Northwest Territories'=>'NWT','Yukon'=>'YUK','Nunavut'=>'NUN',
        ],
        'Australia' => [
            'New South Wales'=>'NSW','Victoria'=>'VIC','Queensland'=>'QLD',
            'Western Australia'=>'WAS','South Australia'=>'SAU',
            'Tasmania'=>'TAS','Australian Capital Territory'=>'ACT',
            'Northern Territory'=>'NTR',
        ],
        'New Zealand' => [
            'Auckland'=>'AUK','Wellington'=>'WEL','Canterbury'=>'CAN',
            'Waikato'=>'WAI','Bay of Plenty'=>'BOP','Otago'=>'OTA',
            'Hawke\'s Bay'=>'HBY','Manawatu-Whanganui'=>'MWH',
            'Northland'=>'NOR','Taranaki'=>'TAR',
        ],
        'India' => [
            'Maharashtra'=>'MAH','Uttar Pradesh'=>'UPR','Bihar'=>'BIH',
            'West Bengal'=>'WBN','Madhya Pradesh'=>'MPR','Tamil Nadu'=>'TND',
            'Rajasthan'=>'RAJ','Karnataka'=>'KAR','Gujarat'=>'GUJ',
            'Andhra Pradesh'=>'APR','Odisha'=>'ODI','Telangana'=>'TEL',
            'Kerala'=>'KER','Jharkhand'=>'JHK','Assam'=>'ASS',
            'Punjab'=>'PUN','Chhattisgarh'=>'CGH','Haryana'=>'HAR',
            'Delhi'=>'DEL','Himachal Pradesh'=>'HPR',
        ],
        'China' => [
            'Beijing'=>'BEI','Shanghai'=>'SHA','Guangdong'=>'GUA',
            'Sichuan'=>'SIC','Zhejiang'=>'ZHE','Jiangsu'=>'JIA',
            'Shandong'=>'SHD','Henan'=>'HEN','Hunan'=>'HUN',
            'Hubei'=>'HUB','Fujian'=>'FUJ','Anhui'=>'ANH',
        ],
        'United Arab Emirates' => [
            'Dubai'=>'DUB','Abu Dhabi'=>'ABD','Sharjah'=>'SHA',
            'Ajman'=>'AJM','Ras Al Khaimah'=>'RAK','Fujairah'=>'FUJ',
            'Umm Al Quwain'=>'UAQ',
        ],
        'Saudi Arabia' => [
            'Riyadh'=>'RIY','Mecca'=>'MEC','Medina'=>'MED',
            'Eastern Province'=>'EAP','Asir'=>'ASI','Tabuk'=>'TAB',
            'Hail'=>'HAI','Jizan'=>'JIZ','Najran'=>'NAJ','Al Jouf'=>'ALJ',
        ],
        'Malaysia' => [
            'Kuala Lumpur'=>'KUL','Selangor'=>'SEL','Johor'=>'JOH',
            'Penang'=>'PEN','Sabah'=>'SAB','Sarawak'=>'SAR',
            'Perak'=>'PEK','Kedah'=>'KED','Pahang'=>'PAH',
            'Negeri Sembilan'=>'NSM','Terengganu'=>'TRG','Kelantan'=>'KEL',
            'Perlis'=>'PER','Labuan'=>'LAB','Putrajaya'=>'PUT',
        ],
        'Singapore' => [
            'Central Singapore'=>'CEN','East Singapore'=>'EAS',
            'North Singapore'=>'NOR','North-East Singapore'=>'NEA',
            'West Singapore'=>'WES',
        ],
        'Jamaica' => [
            'Kingston'=>'KIN','Saint Andrew'=>'SAN','Saint Catherine'=>'SCA',
            'Clarendon'=>'CLA','Manchester'=>'MAN','Saint Elizabeth'=>'SEL',
            'Westmoreland'=>'WES','Hanover'=>'HAN','Saint James'=>'SJA',
            'Trelawny'=>'TRE','Saint Ann'=>'SAA','Saint Mary'=>'SMA',
            'Portland'=>'POR','Saint Thomas'=>'STH',
        ],
        'Trinidad and Tobago' => [
            'Port of Spain'=>'POS','San Fernando'=>'SNF','Chaguanas'=>'CHA',
            'Arima'=>'ARI','Point Fortin'=>'POF','Tobago'=>'TOB',
        ],
        'Barbados' => [
            'Bridgetown'=>'BRI','Saint Michael'=>'SMI','Christ Church'=>'CCH',
            'Saint Philip'=>'SPH','Saint George'=>'SGE','Saint James'=>'SJA',
        ],
        'Brazil' => [
            'São Paulo'=>'SAO','Rio de Janeiro'=>'RIO','Minas Gerais'=>'MIG',
            'Bahia'=>'BAH','Paraná'=>'PAR','Rio Grande do Sul'=>'RGS',
            'Pernambuco'=>'PER','Ceará'=>'CEA','Pará'=>'PAA',
            'Maranhão'=>'MAR','Amazonas'=>'AMA','Goiás'=>'GOI',
        ],
        'Other' => [
            'Not Listed'=>'OTH',
        ],
    ];
}

/**
 * Returns a flat sorted list of country names.
 */
function countriesList(): array
{
    $countries = array_keys(worldCountriesAndStates());
    // Nigeria first, Other last, everything else alphabetical
    $rest = array_filter($countries, fn($c) => $c !== 'Nigeria' && $c !== 'Other');
    sort($rest);
    return array_merge(['Nigeria'], array_values($rest), ['Other']);
}

/**
 * Backward-compat shim — returns Nigerian states as a flat list.
 */
function nigerianStates(): array
{
    return array_keys(worldCountriesAndStates()['Nigeria']);
}

// LOCATION CODE LOOKUP (state-level for all countries)
// ═══════════════════════════════════════════════════════════════

function getLocationCode(string $state, string $country): string
{
    $all     = worldCountriesAndStates();
    $country = trim($country);
    $state   = trim($state);

    // Try exact country match
    foreach ($all as $cName => $stateMap) {
        if (strcasecmp($cName, $country) === 0) {
            // Try exact state match (case-insensitive)
            foreach ($stateMap as $sName => $code) {
                if (strcasecmp($sName, $state) === 0) {
                    return $code;
                }
            }
            // State not in map — derive from state name
            return strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $state), 0, 3)) ?: 'OTH';
        }
    }

    // Country not in map — use first 3 letters of country
    return strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $country), 0, 3)) ?: 'OTH';
}

// ═══════════════════════════════════════════════════════════════
// MEMBERSHIP ID GENERATION
// Format: 08/TUN/XXX/0001
// Uses SELECT ... FOR UPDATE to guarantee uniqueness under concurrency.
// ═══════════════════════════════════════════════════════════════

function generateMembershipId(int $userId, string $state, string $country): array
{
    $db   = getDB();
    $code = getLocationCode($state, $country);

    $db->beginTransaction();

    try {
        // Lock this location's row
        $stmt = $db->prepare(
            'SELECT last_serial FROM membership_serials WHERE location_code = :code FOR UPDATE'
        );
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch();

        if ($row) {
            $serial = $row['last_serial'] + 1;
            $db->prepare('UPDATE membership_serials SET last_serial = :s WHERE location_code = :c')
               ->execute([':s' => $serial, ':c' => $code]);
        } else {
            $serial = 1;
            $db->prepare('INSERT INTO membership_serials (location_code, last_serial) VALUES (:c, :s)')
               ->execute([':c' => $code, ':s' => $serial]);
        }

        $membershipId = sprintf('08/TUN/%s/%04d', $code, $serial);

        $db->commit();

        return [
            'membership_id'  => $membershipId,
            'location_code'  => $code,
            'serial_number'  => $serial,
        ];
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/**
 * If a member's membership ID was generated with an incomplete location (the 'OTH'
 * fallback — e.g. a bulk-uploaded member who hadn't set their state yet), regenerate
 * it now that real state/country info is available. Keeps the same 08/TUN/XXX/0000
 * format, just with the correct location code and a fresh serial under that location.
 * No-op if the member has no membership yet, or their code isn't the placeholder.
 */
function regenerateMembershipIdIfPlaceholder(int $userId, string $state, string $country): void
{
    $db   = getDB();
    $stmt = $db->prepare('SELECT id, location_code FROM memberships WHERE user_id = :uid');
    $stmt->execute([':uid' => $userId]);
    $membership = $stmt->fetch();

    if (!$membership || $membership['location_code'] !== 'OTH') {
        return;
    }

    $newCode = getLocationCode($state, $country);
    if ($newCode === 'OTH') {
        return;
    }

    $ids = generateMembershipId($userId, $state, $country);
    $db->prepare(
        'UPDATE memberships SET membership_id = :mid, location_code = :loc, serial_number = :ser, updated_at = NOW()
         WHERE user_id = :uid'
    )->execute([
        ':mid' => $ids['membership_id'],
        ':loc' => $ids['location_code'],
        ':ser' => $ids['serial_number'],
        ':uid' => $userId,
    ]);

    auditLog('membership_id_regenerated', "Membership ID updated to {$ids['membership_id']} after profile completion", $userId);
}

// ═══════════════════════════════════════════════════════════════
// REGISTRATION FEE + PERIODIC DUES
// ═══════════════════════════════════════════════════════════════

/** Ensure the dues-period columns/settings exist even if the migration .sql was never run by hand. */
function ensureDuesSchema(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $db = getDB();
    try {
        $db->query('SELECT payment_type, dues_period FROM payments LIMIT 0');
    } catch (\PDOException $e) {
        $db->exec("ALTER TABLE payments ADD COLUMN payment_type ENUM('registration','dues') NOT NULL DEFAULT 'dues' AFTER method");
        $db->exec("ALTER TABLE payments ADD COLUMN dues_period ENUM('monthly','quarterly','biannual','annually') DEFAULT NULL AFTER payment_type");
    }

    if (getSetting('registration_fee', '') === '') {
        updateSetting('registration_fee', getSetting('membership_fee', '5000'));
    }
    if (getSetting('dues_monthly', '') === '') {
        updateSetting('dues_monthly', '1000');
    }
}

function duesPeriodMonths(string $period): int
{
    return match ($period) {
        'monthly'   => 1,
        'quarterly' => 3,
        'biannual'  => 6,
        'annually'  => 12,
        default     => 12,
    };
}

function duesAmountForPeriod(string $period): float
{
    return (float)getSetting('dues_monthly', '1000') * duesPeriodMonths($period);
}

function duesPeriodLabel(string $period): string
{
    return match ($period) {
        'monthly'   => 'Monthly',
        'quarterly' => 'Quarterly',
        'biannual'  => 'Biannual',
        'annually'  => 'Annually',
        default     => ucfirst($period),
    };
}

/**
 * Finalize a successfully-verified/approved payment. The one-time registration fee
 * activates membership for its first month; dues payments activate or extend membership
 * by whichever period was paid for. Always returns the resulting membership row.
 */
function finalizePaymentSuccess(array $payment): ?array
{
    $period = ($payment['payment_type'] ?? 'dues') === 'registration'
        ? 'monthly'
        : ($payment['dues_period'] ?? 'annually');

    activateMembership((int)$payment['user_id'], $period);
    return getUserMembership((int)$payment['user_id']);
}

// ═══════════════════════════════════════════════════════════════
// MEMBERSHIP ACTIVATION
// ═══════════════════════════════════════════════════════════════

function activateMembership(int $userId, string $duesPeriod = 'annually'): bool
{
    $db   = getDB();
    $user = getUserById($userId);

    if (!$user) {
        return false;
    }

    // Check if membership record already exists
    $stmt = $db->prepare('SELECT id, status FROM memberships WHERE user_id = :uid');
    $stmt->execute([':uid' => $userId]);
    $existing = $stmt->fetch();

    $months     = duesPeriodMonths($duesPeriod);
    $startDate  = date('Y-m-d');
    $expiryDate = date('Y-m-d', strtotime("+{$months} months"));

    if ($existing) {
        // Renew / activate existing
        $db->prepare(
            'UPDATE memberships
             SET status = "active",
                 membership_start_date  = :start,
                 membership_expiry_date = :expiry,
                 updated_at = NOW()
             WHERE user_id = :uid'
        )->execute([':start' => $startDate, ':expiry' => $expiryDate, ':uid' => $userId]);
    } else {
        // Create new membership record
        $ids = generateMembershipId($userId, $user['state'] ?? '', $user['country']);

        $db->prepare(
            'INSERT INTO memberships
             (user_id, membership_id, location_code, serial_number, status, membership_start_date, membership_expiry_date)
             VALUES (:uid, :mid, :loc, :ser, "active", :start, :expiry)'
        )->execute([
            ':uid'    => $userId,
            ':mid'    => $ids['membership_id'],
            ':loc'    => $ids['location_code'],
            ':ser'    => $ids['serial_number'],
            ':start'  => $startDate,
            ':expiry' => $expiryDate,
        ]);
    }

    return true;
}

// ═══════════════════════════════════════════════════════════════
// STALE PENDING USER CLEANUP
// Deletes member accounts older than $days days that never
// completed payment. Runs at most once per hour (tracked in
// settings) so it adds no meaningful overhead per request.
// ═══════════════════════════════════════════════════════════════

function cleanupStalePendingUsers(int $days = 7): int
{
    $db = getDB();

    // Rate-limit: run at most once per hour
    $lastRun = (int)getSetting('_cleanup_last_run', '0');
    if (time() - $lastRun < 3600) {
        return 0;
    }

    // Update the timestamp first so concurrent requests don't pile up
    updateSetting('_cleanup_last_run', (string)time());

    // Find stale users: registered > $days days ago, no successful payment
    $stmt = $db->prepare(
        'SELECT u.id FROM users u
         WHERE u.role = "member"
           AND u.created_at < NOW() - INTERVAL :days DAY
           AND NOT EXISTS (
               SELECT 1 FROM payments p
               WHERE p.user_id = u.id AND p.status = "success"
           )'
    );
    $stmt->execute([':days' => $days]);
    $stale = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($stale)) {
        return 0;
    }

    // Delete them — payments and memberships cascade automatically
    $placeholders = implode(',', array_fill(0, count($stale), '?'));
    $del = $db->prepare("DELETE FROM users WHERE id IN ($placeholders)");
    $del->execute($stale);

    return count($stale);
}

/** Check and expire memberships that have passed their expiry date. */
function checkAndExpireMembership(int $userId): void
{
    getDB()->prepare(
        'UPDATE memberships
         SET status = "expired"
         WHERE user_id = :uid
           AND status = "active"
           AND membership_expiry_date < CURDATE()'
    )->execute([':uid' => $userId]);
}

/**
 * Send expiry reminder emails (7-day and 30-day).
 * Throttled to run at most once per day via the settings table.
 * Returns ['sent' => int, 'skipped' => bool].
 */
function sendExpiryReminders(): array
{
    $lastRun = getSetting('last_expiry_reminder_run', '');
    if ($lastRun === date('Y-m-d')) {
        return ['sent' => 0, 'skipped' => true];
    }

    // First expire any memberships that passed their date
    getDB()->exec(
        'UPDATE memberships SET status = "expired"
         WHERE status = "active" AND membership_expiry_date < CURDATE()'
    );

    $sent = 0;
    foreach ([7, 30] as $days) {
        $stmt = getDB()->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.email,
                    m.membership_expiry_date
             FROM users u
             JOIN memberships m ON m.user_id = u.id
             WHERE m.status = "active"
               AND m.membership_expiry_date = DATE_ADD(CURDATE(), INTERVAL :d DAY)
               AND u.is_active = 1'
        );
        $stmt->execute([':d' => $days]);
        $members = $stmt->fetchAll();

        foreach ($members as $member) {
            // Lazy-load mailer only when needed
            if (!function_exists('sendExpiryWarningEmail')) {
                require_once ROOT_PATH . '/includes/mailer.php';
            }
            if (sendExpiryWarningEmail($member, $member['membership_expiry_date'], $days)) {
                $sent++;
            }
        }
    }

    updateSetting('last_expiry_reminder_run', date('Y-m-d'));
    if ($sent > 0) {
        auditLog('expiry_reminders', "Sent {$sent} expiry reminder email(s)");
    }

    return ['sent' => $sent, 'skipped' => false];
}

// ═══════════════════════════════════════════════════════════════
// USER HELPERS
// ═══════════════════════════════════════════════════════════════

function getUserById(int $id): ?array
{
    $stmt = getDB()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

/**
 * Returns the full URL to the user's avatar, or a UI Avatars fallback.
 */
function userAvatarUrl(array $user): string
{
    if (!empty($user['profile_picture'])) {
        return BASE_URL . '/assets/uploads/avatars/' . rawurlencode($user['profile_picture']);
    }
    $name = urlencode(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')));
    return 'https://ui-avatars.com/api/?name=' . $name . '&background=1a237e&color=fff&size=128&bold=true';
}

function getUserMembership(int $userId): ?array
{
    $stmt = getDB()->prepare('SELECT * FROM memberships WHERE user_id = :uid LIMIT 1');
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetch() ?: null;
}

function getUserLatestPayment(int $userId): ?array
{
    $stmt = getDB()->prepare(
        'SELECT * FROM payments WHERE user_id = :uid ORDER BY created_at DESC LIMIT 1'
    );
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetch() ?: null;
}

// ═══════════════════════════════════════════════════════════════
// PAYMENT HELPERS
// ═══════════════════════════════════════════════════════════════

function generateReference(): string
{
    return 'TUN-' . strtoupper(bin2hex(random_bytes(8))) . '-' . time();
}

// ═══════════════════════════════════════════════════════════════
// FILE UPLOAD
// ═══════════════════════════════════════════════════════════════

function validateAndSaveUpload(array $file, string $destDir): array
{
    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'];
    $allowedExts  = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];
    $maxSize      = 10 * 1024 * 1024; // 10 MB

    $uploadErrors = [
        UPLOAD_ERR_INI_SIZE   => 'File too large (exceeds server limit of ' . ini_get('upload_max_filesize') . ').',
        UPLOAD_ERR_FORM_SIZE  => 'File too large (exceeds form limit).',
        UPLOAD_ERR_PARTIAL    => 'File only partially uploaded. Please try again.',
        UPLOAD_ERR_NO_FILE    => 'No file selected.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server error: missing temp folder. Contact the administrator.',
        UPLOAD_ERR_CANT_WRITE => 'Server error: failed to write file to disk.',
        UPLOAD_ERR_EXTENSION  => 'Upload blocked by a server extension.',
    ];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $msg = $uploadErrors[$file['error']] ?? 'Upload error (code: ' . $file['error'] . '). Please try again.';
        return ['ok' => false, 'error' => $msg];
    }

    if ($file['size'] > $maxSize) {
        return ['ok' => false, 'error' => 'File too large (max 10 MB).'];
    }

    // Reject filenames with multiple extensions (e.g. evil.php.jpg → last ext is jpg but be safe)
    $originalName = $file['name'];
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Invalid file type. Allowed: JPG, PNG, GIF, PDF.'];
    }

    // Server-side MIME check (not trusting client-supplied Content-Type)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowedMimes, true)) {
        return ['ok' => false, 'error' => 'File content does not match an allowed type (detected: ' . htmlspecialchars($mime, ENT_QUOTES) . ').'];
    }

    // For image files, verify they are actually valid images (rejects PHP disguised as JPEG, etc.)
    $imageMimes = ['image/jpeg', 'image/png', 'image/gif'];
    if (in_array($mime, $imageMimes, true)) {
        if (@getimagesize($file['tmp_name']) === false) {
            return ['ok' => false, 'error' => 'Uploaded image file appears to be corrupt or invalid.'];
        }
    }

    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }

    // Protect upload directory from PHP execution (belt-and-suspenders vs server misconfig)
    $htaccess = rtrim($destDir, '/') . '/.htaccess';
    if (!file_exists($htaccess)) {
        file_put_contents($htaccess,
            "Options -Indexes\n" .
            "<FilesMatch \"\\.php$\">\n  Deny from all\n</FilesMatch>\n"
        );
    }

    // Random filename — prevents path traversal and filename guessing
    $newName  = bin2hex(random_bytes(16)) . '.' . $ext;
    $fullPath = rtrim($destDir, '/') . '/' . $newName;

    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        return ['ok' => false, 'error' => 'Failed to save file. Check directory permissions.'];
    }

    // Strip any execute permissions (rw-r--r--)
    @chmod($fullPath, 0644);

    return ['ok' => true, 'filename' => $newName];
}

// ═══════════════════════════════════════════════════════════════
// FLASH MESSAGES
// ═══════════════════════════════════════════════════════════════

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function renderFlash(): string
{
    $flash = getFlash();
    if (!$flash) {
        return '';
    }

    $iconMap = [
        'success' => 'bi-check-circle-fill',
        'error'   => 'bi-x-circle-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'info'    => 'bi-info-circle-fill',
    ];
    $colorMap = [
        'success' => '#198754',
        'error'   => '#dc3545',
        'warning' => '#e65100',
        'info'    => '#0077b6',
    ];

    $type  = $flash['type'];
    $icon  = $iconMap[$type]  ?? 'bi-info-circle-fill';
    $color = $colorMap[$type] ?? '#0077b6';
    $msg   = $flash['message'];
    $id    = 'flash-' . substr(md5(uniqid()), 0, 8);

    // Pure CSS/JS notification — no Bootstrap JS dependency.
    // Uses DOMContentLoaded so it works whether script runs
    // before or after the DOM is ready.
    return <<<HTML
    <style>
      @keyframes slideInRight {
        from {
          opacity: 0;
          transform: translateX(calc(100% + 30px));
        }
        to {
          opacity: 1;
          transform: translateX(0);
        }
      }
      @keyframes slideOutRight {
        from {
          opacity: 1;
          transform: translateX(0);
        }
        to {
          opacity: 0;
          transform: translateX(calc(100% + 30px));
        }
      }
      @keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.85; }
      }
      .flash-notification {
        animation: slideInRight 0.4s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
      }
      .flash-notification.removing {
        animation: slideOutRight 0.4s ease-out forwards;
      }
      .flash-notification.pulse {
        animation: pulse 0.6s ease-in-out;
      }
    </style>
    <div id="{$id}" class="flash-notification pulse" role="alert" aria-live="assertive" style="
        position:fixed; top:20px; right:20px; z-index:99999;
        min-width:300px; max-width:420px;
        background:{$color};
        border-radius:12px;
        border-left:5px solid rgba(0,0,0,.15);
        box-shadow:0 12px 48px rgba(0,0,0,.32), 0 2px 12px rgba(0,0,0,.16);
        overflow:hidden;
        font-family:inherit;">
      <div style="display:flex;align-items:center;gap:12px;padding:15px 18px;">
        <i class="bi {$icon}" style="color:#fff;font-size:1.25rem;flex-shrink:0;"></i>
        <span style="color:#fff;font-weight:600;font-size:.95rem;flex-grow:1;line-height:1.5;">{$msg}</span>
        <button onclick="document.getElementById('{$id}').classList.add('removing'); setTimeout(() => document.getElementById('{$id}').remove(), 400);"
                style="background:none;border:none;color:rgba(255,255,255,.85);
                       cursor:pointer;font-size:1.4rem;padding:0;line-height:1;flex-shrink:0;transition:color .2s;"
                onmouseover="this.style.color='rgba(255,255,255,1)'"
                onmouseout="this.style.color='rgba(255,255,255,.85)'"
                aria-label="Close">&times;</button>
      </div>
      <div style="height:3px;background:rgba(255,255,255,.15);overflow:hidden;">
        <div id="{$id}-bar" style="height:100%;background:rgba(255,255,255,.35);width:100%;
                                    transition:width 6s linear;"></div>
      </div>
    </div>
    <script>
    (function(){
      function _showFlash(){
        var el  = document.getElementById('{$id}');
        var bar = document.getElementById('{$id}-bar');
        if(!el) return;
        // Start progress bar drain
        requestAnimationFrame(function(){
          if(bar) bar.style.width = '0%';
        });
        // Auto-dismiss after 6s
        setTimeout(function(){
          el.classList.add('removing');
          setTimeout(function(){ if(el.parentNode) el.parentNode.removeChild(el); }, 400);
        }, 6000);
      }
      if(document.readyState === 'loading'){
        document.addEventListener('DOMContentLoaded', _showFlash);
      } else {
        _showFlash();
      }
    })();
    </script>
    HTML;
}

// ═══════════════════════════════════════════════════════════════
// CSRF
// ═══════════════════════════════════════════════════════════════

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(string $token = ''): void
{
    if ($token === '') $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrfToken(), $token)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}

/** Silent variant — returns false instead of dying (for AJAX endpoints). */
function verifyCsrfSilent(string $token): bool
{
    return hash_equals(csrfToken(), $token);
}

function csrfField(): string
{
    $token = htmlspecialchars(csrfToken(), ENT_QUOTES);
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

// ═══════════════════════════════════════════════════════════════
// FORMATTING
// ═══════════════════════════════════════════════════════════════

function formatCurrency(float $amount, string $symbol = '₦'): string
{
    return $symbol . number_format($amount, 2);
}

function formatDate(?string $date, string $fmt = 'd M Y'): string
{
    if (!$date) {
        return 'N/A';
    }
    return date($fmt, strtotime($date));
}

function daysRemaining(?string $expiryDate): int
{
    if (!$expiryDate) {
        return 0;
    }
    $diff = (new DateTime('today'))->diff(new DateTime($expiryDate));
    return $diff->invert ? 0 : (int)$diff->days;
}

// ═══════════════════════════════════════════════════════════════
// REDIRECT
// ═══════════════════════════════════════════════════════════════

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

// ═══════════════════════════════════════════════════════════════
// SANITIZE
// ═══════════════════════════════════════════════════════════════

function sanitize(mixed $val): string
{
    return htmlspecialchars(trim((string)$val), ENT_QUOTES, 'UTF-8');
}


function graduationYears(): array
{
    $years = [];
    for ($y = (int)date('Y'); $y >= 1970; $y--) {
        $years[] = $y;
    }
    return $years;
}

// ═══════════════════════════════════════════════════════════════
// RATE LIMITING
// ═══════════════════════════════════════════════════════════════

/** Record a login attempt for an identifier (email or IP). */
function recordLoginAttempt(string $identifier): void
{
    getDB()->prepare('INSERT INTO login_attempts (identifier) VALUES (:id)')
           ->execute([':id' => $identifier]);
}

/** Count login attempts for an identifier in the last N minutes. */
function countRecentAttempts(string $identifier, int $minutes = 15): int
{
    $stmt = getDB()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE identifier = :id
           AND attempted_at >= DATE_SUB(NOW(), INTERVAL :m MINUTE)'
    );
    $stmt->execute([':id' => $identifier, ':m' => $minutes]);
    return (int)$stmt->fetchColumn();
}

/** Remove old login attempt records (housekeeping). */
function clearOldAttempts(int $olderThanMinutes = 60): void
{
    getDB()->prepare(
        'DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL :m MINUTE)'
    )->execute([':m' => $olderThanMinutes]);
}

/** Returns true if the identifier is currently rate-limited (≥5 attempts in 15 min). */
function isRateLimited(string $identifier): bool
{
    return countRecentAttempts($identifier) >= 5;
}

// ═══════════════════════════════════════════════════════════════
// AUDIT LOG
// ═══════════════════════════════════════════════════════════════

function auditLog(string $action, string $description = '', ?int $userId = null): void
{
    if ($userId === null) {
        $userId = $_SESSION['user_id'] ?? null;
    }
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['REMOTE_ADDR']
        ?? null;

    getDB()->prepare(
        'INSERT INTO audit_log (user_id, action, description, ip_address)
         VALUES (:uid, :action, :desc, :ip)'
    )->execute([
        ':uid'    => $userId,
        ':action' => $action,
        ':desc'   => $description,
        ':ip'     => $ip ? substr($ip, 0, 45) : null,
    ]);
}

/** Alias for auditLog() with (userId, action, description) parameter order used by loan pages. */
function logAudit(int $userId, string $action, string $description = ''): void
{
    auditLog($action, $description, $userId);
}

/**
 * Delete every piece of data belonging to a user across all related tables, then the
 * user row itself. Caller is responsible for wrapping this in a transaction (and for
 * any pre-checks, e.g. blocking deletion of users with active loans, where relevant).
 */
function cascadeDeleteUserData(PDO $db, int $uid, string $email, ?string $avatarFile): void
{
    // Auth & session data
    $db->prepare('DELETE FROM login_attempts WHERE identifier = :e')->execute([':e' => $email]);
    $db->prepare('DELETE FROM password_resets WHERE email = :e')->execute([':e' => $email]);
    $db->prepare('DELETE FROM two_factor_codes WHERE user_id = :uid')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM notifications WHERE user_id = :uid')->execute([':uid' => $uid]);

    // Events
    $db->prepare('DELETE FROM event_rsvps WHERE user_id = :uid')->execute([':uid' => $uid]);

    // Forum — delete user's likes, posts, and topics (user_id is NOT NULL so cannot anonymise)
    $db->prepare('DELETE FROM forum_likes WHERE user_id = :uid')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM forum_posts  WHERE user_id = :uid')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM forum_topics WHERE user_id = :uid')->execute([':uid' => $uid]);

    // Committees
    $db->prepare('DELETE FROM committee_members WHERE user_id = :uid')->execute([':uid' => $uid]);
    // committees.created_by and committee_reports.uploaded_by are NOT NULL with ON DELETE
    // CASCADE — cannot be nulled, so any committee/report this user created cascade-deletes
    // automatically when the user row is removed below.

    // Elections
    $db->prepare('DELETE FROM election_votes WHERE voter_id = :uid')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM election_applications WHERE user_id = :uid')->execute([':uid' => $uid]);
    // nominations table only exists after migration — skip safely if absent
    try {
        $db->prepare('DELETE FROM election_nominations WHERE nominator_id = :uid')->execute([':uid' => $uid]);
        $db->prepare('DELETE FROM election_nominations WHERE nominee_id = :uid')->execute([':uid' => $uid]);
    } catch (PDOException $ignored) {}

    // Donations — donation_payments.recorded_by and donation_withdrawals.withdrawn_by
    // both have their own FK (SET NULL / CASCADE respectively) that fires automatically
    // when the user row is removed below; donation_payments has no user_id column.

    // Loans
    $db->prepare('UPDATE loan_repayments SET recorded_by = NULL WHERE recorded_by = :uid')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM loan_repayments WHERE loan_id IN (SELECT id FROM loans WHERE user_id = :uid)')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM loan_guarantors WHERE guarantor_user_id = :uid')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM loans WHERE user_id = :uid')->execute([':uid' => $uid]);

    // Membership & payments
    $db->prepare('DELETE FROM payments WHERE user_id = :uid')->execute([':uid' => $uid]);
    $db->prepare('DELETE FROM memberships WHERE user_id = :uid')->execute([':uid' => $uid]);

    // Audit log — keep entries but remove user link
    $db->prepare('UPDATE audit_log SET user_id = NULL WHERE user_id = :uid')->execute([':uid' => $uid]);
    // announcements.created_by, events.created_by, election_positions.created_by, and
    // forum_categories.created_by are all NOT NULL with ON DELETE CASCADE — same as
    // committees above, these cascade-delete automatically with the user row.

    // Delete avatar file
    if (!empty($avatarFile)) {
        @unlink(ROOT_PATH . '/assets/uploads/avatars/' . $avatarFile);
    }
}

// ═══════════════════════════════════════════════════════════════
// IN-APP NOTIFICATIONS
// ═══════════════════════════════════════════════════════════════

function pushNotification(int $userId, string $title, string $message = '', string $link = '', string $type = 'info'): void
{
    getDB()->prepare(
        'INSERT INTO notifications (user_id, type, title, message, link)
         VALUES (:uid, :type, :title, :msg, :link)'
    )->execute([
        ':uid'   => $userId,
        ':type'  => $type,
        ':title' => $title,
        ':msg'   => $message,
        ':link'  => $link,
    ]);
}

function getUnreadNotificationCount(int $userId): int
{
    $stmt = getDB()->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0'
    );
    $stmt->execute([':uid' => $userId]);
    return (int)$stmt->fetchColumn();
}

function getRecentNotifications(int $userId, int $limit = 10): array
{
    $stmt = getDB()->prepare(
        'SELECT * FROM notifications WHERE user_id = :uid
         ORDER BY created_at DESC LIMIT :lim'
    );
    $stmt->bindValue(':uid', $userId, \PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit,  \PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function markNotificationsRead(int $userId): void
{
    getDB()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid')
           ->execute([':uid' => $userId]);
}

/**
 * Send a notification to all active members (or a subset by role).
 * Returns the number of users notified.
 */
function broadcastNotification(string $title, string $message, string $link = '', string $type = 'info', string $role = 'all'): int
{
    $db    = getDB();
    $where = $role === 'all'
        ? 'WHERE is_active = 1 AND role = "member"'
        : 'WHERE is_active = 1 AND role = :role';

    $stmt = $db->prepare("SELECT id FROM users {$where}");
    if ($role !== 'all') {
        $stmt->execute([':role' => $role]);
    } else {
        $stmt->execute();
    }
    $users = $stmt->fetchAll(\PDO::FETCH_COLUMN);

    if (empty($users)) return 0;

    $ins = $db->prepare(
        'INSERT INTO notifications (user_id, type, title, message, link)
         VALUES (:uid, :type, :title, :msg, :link)'
    );
    foreach ($users as $uid) {
        $ins->execute([
            ':uid'   => (int)$uid,
            ':type'  => $type,
            ':title' => $title,
            ':msg'   => $message,
            ':link'  => $link,
        ]);
    }
    return count($users);
}

// ═══════════════════════════════════════════════════════════════
// PROFILE COMPLETENESS
// ═══════════════════════════════════════════════════════════════

/**
 * Returns [percentage, missing_fields[]] for a user array.
 */
function profileCompleteness(array $user): array
{
    $fields = [
        'first_name'      => 'First name',
        'last_name'       => 'Last name',
        'email'           => 'Email address',
        'phone'           => 'Phone number',
        'state'           => 'State / Location',
        'department'      => 'Department / Faculty',
        'graduation_year' => 'Graduation year',
        'profile_picture' => 'Profile photo',
        'matric_number'   => 'Matriculation number',
    ];

    $filled  = 0;
    $missing = [];
    foreach ($fields as $key => $label) {
        if (!empty($user[$key])) {
            $filled++;
        } else {
            $missing[] = $label;
        }
    }

    $pct = (int)round($filled / count($fields) * 100);
    return ['pct' => $pct, 'missing' => $missing];
}

// ═══════════════════════════════════════════════════════════════
// PASSWORD RESET
// ═══════════════════════════════════════════════════════════════

function createPasswordResetToken(string $email): ?string
{
    $stmt = getDB()->prepare('SELECT id FROM users WHERE email = :e AND is_active = 1 AND is_demo = 0 LIMIT 1');
    $stmt->execute([':e' => $email]);
    if (!$stmt->fetch()) return null;

    // Invalidate previous tokens
    getDB()->prepare('UPDATE password_resets SET used = 1 WHERE email = :e')
           ->execute([':e' => $email]);

    $token = bin2hex(random_bytes(32));
    $exp   = date('Y-m-d H:i:s', strtotime('+1 hour'));

    getDB()->prepare(
        'INSERT INTO password_resets (email, token, expires_at) VALUES (:e, :t, :exp)'
    )->execute([':e' => $email, ':t' => $token, ':exp' => $exp]);

    return $token;
}

function validateResetToken(string $token): ?array
{
    $stmt = getDB()->prepare(
        'SELECT pr.*, u.id AS user_id, u.first_name, u.last_name
         FROM password_resets pr
         JOIN users u ON u.email = pr.email
         WHERE pr.token = :t AND pr.used = 0 AND pr.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([':t' => $token]);
    return $stmt->fetch() ?: null;
}

function consumeResetToken(string $token, string $newPassword): bool
{
    $row = validateResetToken($token);
    if (!$row) return false;

    $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
    getDB()->prepare('UPDATE users SET password = :pw, password_changed_at = NOW() WHERE id = :id')
           ->execute([':pw' => $hash, ':id' => (int)$row['user_id']]);
    getDB()->prepare('UPDATE password_resets SET used = 1 WHERE token = :t')
           ->execute([':t' => $token]);

    return true;
}

// ═══════════════════════════════════════════════════════════════
// 2FA (authenticator app / TOTP — RFC 6238)
// ═══════════════════════════════════════════════════════════════

function base32Encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $char) {
        $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }
    $encoded = '';
    foreach (str_split($bits, 5) as $chunk) {
        $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        $encoded .= $alphabet[bindec($chunk)];
    }
    return $encoded;
}

function base32Decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32  = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32));
    $bits = '';
    foreach (str_split($b32) as $char) {
        $pos = strpos($alphabet, $char);
        if ($pos === false) continue;
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) < 8) continue;
        $bytes .= chr(bindec($byte));
    }
    return $bytes;
}

/** Generates a random base32 secret (20 raw bytes = 32 base32 chars — standard TOTP key length). */
function generateTotpSecret(): string
{
    return base32Encode(random_bytes(20));
}

function getTotpCode(string $secretBase32, ?int $timestamp = null, int $period = 30, int $digits = 6): string
{
    $counter    = intdiv($timestamp ?? time(), $period);
    $binCounter = pack('N*', 0) . pack('N*', $counter);
    $key        = base32Decode($secretBase32);
    $hash       = hash_hmac('sha1', $binCounter, $key, true);
    $offset     = ord(substr($hash, -1)) & 0x0F;
    $truncated  = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;
    return str_pad((string)($truncated % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
}

/** Accepts a code from the current or adjacent time step to tolerate clock drift. */
function verifyTotpCode(string $secretBase32, string $code, int $window = 1, int $period = 30): bool
{
    $code = trim($code);
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $now = time();
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(getTotpCode($secretBase32, $now + ($i * $period), $period), $code)) {
            return true;
        }
    }
    return false;
}

/** Builds an otpauth:// URI (Google Authenticator Key URI Format) for QR-code setup. */
function getTotpUri(string $secretBase32, string $accountLabel, string $issuer): string
{
    $labelPath = rawurlencode($issuer) . ':' . rawurlencode($accountLabel);
    return "otpauth://totp/{$labelPath}?secret={$secretBase32}&issuer=" . rawurlencode($issuer)
         . '&algorithm=SHA1&digits=6&period=30';
}

// ═══════════════════════════════════════════════════════════════
// DONATION HELPERS
// ═══════════════════════════════════════════════════════════════

/** True if a campaign is still accepting donations (not expired, not reached target). */
function isDonationCampaignOpen(array $campaign): bool
{
    if (($campaign['status'] ?? '') !== 'active') return false;
    if (!empty($campaign['end_date']) && strtotime($campaign['end_date']) < time()) return false;
    if (!empty($campaign['target_amount']) && !empty($campaign['raised'])) {
        if ((float)$campaign['raised'] >= (float)$campaign['target_amount']) return false;
    }
    return true;
}

// ═══════════════════════════════════════════════════════════════
// LOAN HELPERS
// ═══════════════════════════════════════════════════════════════

function getLoan(int $loanId): ?array
{
    $stmt = getDB()->prepare(
        'SELECT l.*, u.first_name, u.last_name, u.email, u.phone
         FROM loans l JOIN users u ON u.id = l.user_id
         WHERE l.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $loanId]);
    return $stmt->fetch() ?: null;
}

/** Active loan = any non-terminal status for the user. */
function getUserActiveLoan(int $userId): ?array
{
    $stmt = getDB()->prepare(
        "SELECT * FROM loans
         WHERE user_id = :uid
           AND status NOT IN ('rejected','completed')
         ORDER BY created_at DESC LIMIT 1"
    );
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetch() ?: null;
}

/** Returns true if user has accepted to guarantee a loan that is not yet completed/rejected. */
function isActiveGuarantor(int $userId): bool
{
    $stmt = getDB()->prepare(
        "SELECT COUNT(*) FROM loan_guarantors lg
         JOIN loans l ON l.id = lg.loan_id
         WHERE lg.guarantor_user_id = :uid
           AND lg.status = 'accepted'
           AND l.status NOT IN ('rejected','completed')"
    );
    $stmt->execute([':uid' => $userId]);
    return (int)$stmt->fetchColumn() > 0;
}

/** Returns the loan(s) the user is actively guaranteeing. */
function getActiveGuaranteedLoans(int $userId): array
{
    $stmt = getDB()->prepare(
        "SELECT l.*, u.first_name, u.last_name, lg.status AS guarantor_status
         FROM loan_guarantors lg
         JOIN loans l ON l.id = lg.loan_id
         JOIN users u ON u.id = l.user_id
         WHERE lg.guarantor_user_id = :uid
           AND lg.status = 'accepted'
           AND l.status NOT IN ('rejected','completed')
         ORDER BY l.created_at DESC"
    );
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetchAll();
}

function getLoanGuarantors(int $loanId): array
{
    $stmt = getDB()->prepare(
        'SELECT lg.*, u.first_name, u.last_name, u.email
         FROM loan_guarantors lg
         JOIN users u ON u.id = lg.guarantor_user_id
         WHERE lg.loan_id = :lid'
    );
    $stmt->execute([':lid' => $loanId]);
    return $stmt->fetchAll();
}

function getLoanRepayments(int $loanId): array
{
    $stmt = getDB()->prepare(
        'SELECT lr.*, u.first_name AS rec_first, u.last_name AS rec_last
         FROM loan_repayments lr
         LEFT JOIN users u ON u.id = lr.recorded_by
         WHERE lr.loan_id = :lid
         ORDER BY lr.payment_date DESC, lr.created_at DESC'
    );
    $stmt->execute([':lid' => $loanId]);
    return $stmt->fetchAll();
}

/** True when both guarantors have accepted. */
function loanGuarantorsAllAccepted(int $loanId): bool
{
    $stmt = getDB()->prepare(
        "SELECT COUNT(*) FROM loan_guarantors
         WHERE loan_id = :lid AND status = 'accepted'"
    );
    $stmt->execute([':lid' => $loanId]);
    return (int)$stmt->fetchColumn() >= 2;
}

/** True when at least one guarantor has rejected. */
function loanHasRejection(int $loanId): bool
{
    $stmt = getDB()->prepare(
        "SELECT COUNT(*) FROM loan_guarantors
         WHERE loan_id = :lid AND status = 'rejected'"
    );
    $stmt->execute([':lid' => $loanId]);
    return (int)$stmt->fetchColumn() > 0;
}

/** Remaining balance on a loan. */
function loanBalance(array $loan): float
{
    return max(0, (float)$loan['amount'] - (float)$loan['total_repaid']);
}

/** Human-readable loan status label. */
function loanStatusLabel(string $status): string
{
    return match($status) {
        'pending_guarantors' => 'Awaiting Guarantors',
        'pending_admin'      => 'Pending Admin Approval',
        'approved'           => 'Approved',
        'rejected'           => 'Rejected',
        'active'             => 'Active (Repaying)',
        'completed'          => 'Completed',
        default              => ucfirst($status),
    };
}

function loanStatusBadgeClass(string $status): string
{
    return match($status) {
        'pending_guarantors' => 'bg-warning text-dark',
        'pending_admin'      => 'bg-info text-dark',
        'approved'           => 'bg-primary',
        'rejected'           => 'bg-danger',
        'active'             => 'bg-success',
        'completed'          => 'bg-secondary',
        default              => 'bg-secondary',
    };
}

/** Check consecutive missed months and notify guarantors if threshold reached. */
function checkLoanMissedPayments(int $loanId): void
{
    $loan = getLoan($loanId);
    if (!$loan || $loan['status'] !== 'active') return;

    $lastDate = $loan['last_repayment_date']
        ? new DateTime($loan['last_repayment_date'])
        : new DateTime($loan['disbursed_at'] ?? $loan['approved_at'] ?? $loan['created_at']);

    $monthsElapsed = (int)(new DateTime())->diff($lastDate)->m
        + ((int)(new DateTime())->diff($lastDate)->y * 12);

    if ($monthsElapsed < 1) return;

    getDB()->prepare('UPDATE loans SET consecutive_missed = :m WHERE id = :id')
           ->execute([':m' => $monthsElapsed, ':id' => $loanId]);

    if ($monthsElapsed >= 2) {
        $guarantors = getLoanGuarantors($loanId);
        foreach ($guarantors as $g) {
            if ($g['status'] !== 'accepted') continue;
            pushNotification(
                (int)$g['guarantor_user_id'],
                'Loan Repayment Alert',
                htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name'], ENT_QUOTES) .
                    " has missed {$monthsElapsed} consecutive month(s) of repayment on a loan you guaranteed.",
                BASE_URL . '/pages/my_loans.php',
                'danger'
            );
        }
    }
}

/**
 * Confirm a loan repayment: mark confirmed, update loan balance and status,
 * notify guarantors if fully repaid.
 */
function confirmLoanRepayment(int $repayId, int $loanId, float $principal, string $paymentDate, int $byUserId): void
{
    $db   = getDB();
    $stmt = $db->prepare('SELECT * FROM loans WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $loanId]);
    $loan = $stmt->fetch();
    if (!$loan) return;

    $newTotal  = min((float)$loan['amount'], (float)$loan['total_repaid'] + $principal);
    $newStatus = $newTotal >= (float)$loan['amount'] ? 'completed' : 'active';

    $db->prepare(
        "UPDATE loan_repayments SET status = 'confirmed', verified_by = :vb, verified_at = NOW() WHERE id = :id"
    )->execute([':vb' => $byUserId, ':id' => $repayId]);

    $db->prepare(
        'UPDATE loans SET total_repaid = :tr, status = :s, last_repayment_date = :d,
                          consecutive_missed = 0, updated_at = NOW() WHERE id = :id'
    )->execute([':tr' => $newTotal, ':s' => $newStatus, ':d' => $paymentDate, ':id' => $loanId]);

    if ($newStatus === 'completed') {
        $bStmt = $db->prepare('SELECT first_name, last_name FROM users WHERE id = :id LIMIT 1');
        $bStmt->execute([':id' => $loan['user_id']]);
        $bRow  = $bStmt->fetch();
        $bName = htmlspecialchars(($bRow['first_name'] ?? '') . ' ' . ($bRow['last_name'] ?? ''), ENT_QUOTES);
        foreach (getLoanGuarantors($loanId) as $g) {
            pushNotification(
                (int)$g['guarantor_user_id'],
                'Loan Fully Repaid',
                "{$bName} has fully repaid their loan that you guaranteed. You are now free to apply for loans.",
                BASE_URL . '/pages/my_loans.php',
                'success'
            );
        }
        logAudit((int)$loan['user_id'], 'loan_completed', "Loan #{$loanId} fully repaid");
    }
}
