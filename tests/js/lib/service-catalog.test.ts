import { describe, expect, it } from 'vitest'

import { catalogEntryFor, retentionParts, searchCatalog } from '~/lib/service-catalog'

const entry = (
  key: string,
  name: string,
  rest: Partial<App.Data.CatalogEntryData> = {}
): App.Data.CatalogEntryData => ({
  key,
  name,
  vendor: 'Vendor',
  category: 'analytics',
  description: '',
  privacyPolicyUrl: 'https://vendor.example/privacy',
  hosts: [],
  cookies: [],
  storage: [],
  consentMode: [],
  ...rest,
})

const catalog = [
  entry('matomo', 'Matomo', { cookies: [{ name: '_pk_id*', retentionDays: 393 }] }),
  entry('google-analytics', 'Google Analytics 4', {
    vendor: 'Google Ireland Limited',
    hosts: ['www.googletagmanager.com', '*.google-analytics.com'],
    cookies: [
      { name: '_ga', retentionDays: 730 },
      { name: '_ga_*', retentionDays: 730 },
    ],
  }),
  entry('youtube', 'YouTube', { hosts: ['www.youtube.com'] }),
  entry('app-state', 'App state', { storage: [{ type: 'local', key: 'state:*' }] }),
]

describe('service catalogue', () => {
  it('leads with the popular services while nothing is typed', () => {
    expect(searchCatalog(catalog, '').map((hit) => hit.key)).toEqual([
      'google-analytics',
      'youtube',
      'matomo',
      'app-state',
    ])
  })

  it('finds a service by name first, then by vendor, then by a cookie or host', () => {
    expect(searchCatalog(catalog, 'goo').map((hit) => hit.key)).toEqual(['google-analytics'])
    expect(searchCatalog(catalog, '_pk').map((hit) => hit.key)).toEqual(['matomo'])
    expect(searchCatalog(catalog, 'youtube.com').map((hit) => hit.key)).toEqual(['youtube'])
    expect(searchCatalog(catalog, 'nothing like it')).toEqual([])
  })

  it('ranks a cookie that starts with the term above one that only contains it', () => {
    const ads = entry('ads', 'Ads', { cookies: [{ name: '__gads', retentionDays: 395 }] })
    const analytics = entry('analytics', 'Analytics', {
      cookies: [{ name: '_ga', retentionDays: 730 }],
    })
    expect(searchCatalog([ads, analytics], '_ga').map((hit) => hit.key)).toEqual([
      'analytics',
      'ads',
    ])
  })

  it('matches a finding the way the banner does', () => {
    const find = (type: App.Enums.FindingType, name: string, scope: string | null = null) =>
      catalogEntryFor({ type, name, scope }, catalog)?.key ?? null

    expect(find('cookie', '_ga_ABC123', '.shop.example')).toBe('google-analytics')
    expect(find('cookie', '_gax', '.shop.example')).toBeNull()
    expect(find('cookie', 'NID', '.www.youtube.com')).toBe('youtube')
    expect(find('request', 'region1.google-analytics.com')).toBe('google-analytics')
    expect(find('request', 'google-analytics.com.evil.example')).toBeNull()
    expect(find('storage', 'state:cart', 'local')).toBe('app-state')
    expect(find('storage', 'state:cart', 'session')).toBeNull()
  })

  it('reads a retention in the largest whole unit', () => {
    expect(retentionParts(null)).toEqual({ unit: 'session', count: 0 })
    expect(retentionParts(730)).toEqual({ unit: 'years', count: 2 })
    expect(retentionParts(90)).toEqual({ unit: 'months', count: 3 })
    expect(retentionParts(393)).toEqual({ unit: 'days', count: 393 })
    expect(retentionParts(1)).toEqual({ unit: 'days', count: 1 })
  })
})
