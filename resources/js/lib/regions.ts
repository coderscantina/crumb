/** EU 27 plus Iceland, Liechtenstein and Norway, as App\Support\Regions and the runtime's EEA group. */
export const EEA_COUNTRIES =
  'AT BE BG CY CZ DE DK EE ES FI FR GR HR HU IE IS IT LI LT LU LV MT NL NO PL PT RO SE SI SK'.split(
    ' '
  )

/** Where consent must be asked first (decision 0006); an opt-out default names them with opt-in. */
export const OPT_IN_GROUPS = ['EEA', 'UK', 'CH'] as const

/** ISO 3166-1 alpha-2, every assigned code. */
const COUNTRIES =
  'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(
    ' '
  )

const US_STATES: Record<string, string> = {
  AL: 'Alabama',
  AK: 'Alaska',
  AZ: 'Arizona',
  AR: 'Arkansas',
  CA: 'California',
  CO: 'Colorado',
  CT: 'Connecticut',
  DE: 'Delaware',
  DC: 'District of Columbia',
  FL: 'Florida',
  GA: 'Georgia',
  HI: 'Hawaii',
  ID: 'Idaho',
  IL: 'Illinois',
  IN: 'Indiana',
  IA: 'Iowa',
  KS: 'Kansas',
  KY: 'Kentucky',
  LA: 'Louisiana',
  ME: 'Maine',
  MD: 'Maryland',
  MA: 'Massachusetts',
  MI: 'Michigan',
  MN: 'Minnesota',
  MS: 'Mississippi',
  MO: 'Missouri',
  MT: 'Montana',
  NE: 'Nebraska',
  NV: 'Nevada',
  NH: 'New Hampshire',
  NJ: 'New Jersey',
  NM: 'New Mexico',
  NY: 'New York',
  NC: 'North Carolina',
  ND: 'North Dakota',
  OH: 'Ohio',
  OK: 'Oklahoma',
  OR: 'Oregon',
  PA: 'Pennsylvania',
  RI: 'Rhode Island',
  SC: 'South Carolina',
  SD: 'South Dakota',
  TN: 'Tennessee',
  TX: 'Texas',
  UT: 'Utah',
  VT: 'Vermont',
  VA: 'Virginia',
  WA: 'Washington',
  WV: 'West Virginia',
  WI: 'Wisconsin',
  WY: 'Wyoming',
}

/** Whether a region may only ever be opt-in: the three groups, the EEA's countries, Great Britain. */
export const optInOnly = (region: string): boolean =>
  [...OPT_IN_GROUPS, ...EEA_COUNTRIES, 'GB'].some((code) => code === region)

/**
 * A region key as a person reads it: a country by its name in the given
 * language, a US state as "California (USA)", a group by its own label.
 */
export function regionName(region: string, locale: string, groups: Record<string, string>): string {
  if (region in groups) return groups[region] ?? region
  const names = new Intl.DisplayNames([locale], { type: 'region', fallback: 'none' })
  if (region.startsWith('US-')) {
    const state = US_STATES[region.slice(3)]
    return state ? `${state} (${names.of('US') ?? 'US'})` : region
  }
  try {
    return names.of(region) ?? region
  } catch {
    // Not a region code at all, as a hand-typed override may be.
    return region
  }
}

/**
 * The regions a project can give opt-out: every country outside the opt-in
 * regions, and the US states. Countries first, by name.
 */
export function optOutRegions(locale: string): { value: string; label: string }[] {
  const named = (region: string) => ({ value: region, label: regionName(region, locale, {}) })
  const byLabel = (a: { label: string }, b: { label: string }) =>
    a.label.localeCompare(b.label, locale)

  return [
    ...COUNTRIES.filter((code) => !optInOnly(code))
      .map(named)
      .sort(byLabel),
    ...Object.keys(US_STATES)
      .map((state) => named(`US-${state}`))
      .sort(byLabel),
  ]
}

/** Every country, by name in the given language. */
export function countryOptions(locale: string): { value: string; label: string }[] {
  return COUNTRIES.map((code) => ({ value: code, label: regionName(code, locale, {}) })).sort(
    (a, b) => a.label.localeCompare(b.label, locale)
  )
}
