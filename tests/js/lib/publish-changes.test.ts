import { describe, expect, it } from 'vitest'

import { describeChange, describeDiff } from '~/lib/publish-changes'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()

const change = (
  type: App.Enums.PublishChangeType,
  rest: Partial<App.Data.PublishChangeData> = {}
): App.Data.PublishChangeData => ({
  type,
  key: null,
  name: null,
  from: null,
  to: null,
  count: null,
  asksAgain: false,
  diffs: [],
  ...rest,
})

describe('publish changes', () => {
  it('names a service with the admin label of its categories and where it is edited', () => {
    const line = describeChange(
      change('service-moved', { name: 'Matomo', from: 'analytics', to: 'marketing' }),
      t
    )

    expect(line.text).toBe('Matomo moves from Analytics to Marketing')
    expect(line.section).toBe('services')
  })

  it('says which catalogue version a service was updated to', () => {
    const line = describeChange(
      change('service-updated', {
        key: 'google-analytics',
        name: 'Google Analytics 4',
        to: '1.2.0',
      }),
      t
    )

    expect(line.text).toBe('Google Analytics 4 updated to version 1.2.0')
    expect(line.section).toBe('services')
  })

  it('counts texts and regions in the singular and the plural', () => {
    expect(describeChange(change('texts', { key: 'de', count: 1 }), t).text).toBe(
      'German: 1 text reads differently'
    )
    expect(describeChange(change('texts', { key: 'de', count: 3 }), t).text).toBe(
      'German: 3 texts read differently'
    )
    expect(describeChange(change('policy-regions', { count: 2 }), t).text).toBe(
      '2 regions follow another mode'
    )
  })

  it('keeps the name of a custom category and translates a fixed one', () => {
    expect(
      describeChange(change('category-added', { key: 'social', name: 'Social media' }), t).text
    ).toBe('Social media is a new category')
    expect(
      describeChange(
        change('category-preselected', { key: 'analytics', name: 'Statistik', to: 'on' }),
        t
      ).text
    ).toBe('Analytics is switched on before a choice where opt-out applies')
  })

  it('labels a before and after pair by the link, the banner field or whose text it is', () => {
    const label = (key: string, name: string | null = null) =>
      describeDiff({ key, from: null, to: 'x', name }, t)

    expect(label('imprint')).toBe('Imprint')
    expect(label('banner.title')).toBe('Title')
    expect(label('services.maps.description', 'Maps')).toBe('Maps: description')
  })
})
