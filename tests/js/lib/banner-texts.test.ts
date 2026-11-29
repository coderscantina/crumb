import { describe, expect, it } from 'vitest'

import { splitLinks, withTexts } from '~/lib/banner-texts'

import type { LocaleFile } from '../../../packages/runtime/src/contract'

const file = {
  schema: 1,
  locale: 'en',
  reviewed: true,
  banner: {
    title: 'Cookies',
    description: 'See {privacyPolicy}.',
    acceptAll: 'Accept all',
    rejectAll: 'Reject all',
    settings: 'Settings',
    save: 'Save',
    close: 'Close',
    placeholder: 'Load {service}',
    placeholderLoad: 'Load',
  },
  categories: { analytics: { name: 'Analytics', description: 'Counts visits.' } },
  services: {
    matomo: { name: 'Matomo', vendor: 'InnoCraft', description: 'Stats.', privacyPolicyUrl: '' },
  },
} satisfies LocaleFile

describe('banner texts', () => {
  it('puts the editor texts over the file by path and skips unknown keys', () => {
    const texts = withTexts(file, {
      'banner.title': 'We use cookies',
      'categories.analytics.name': 'Statistics',
      'services.matomo.description': 'Counts visits on our servers.',
      'services.gone.description': 'Not in the file',
    })

    expect(texts.banner.title).toBe('We use cookies')
    expect(texts.categories.analytics?.name).toBe('Statistics')
    expect(texts.services.matomo?.description).toBe('Counts visits on our servers.')
    expect(texts.services.gone).toBeUndefined()
    expect(file.banner.title).toBe('Cookies')
  })

  it('splits a text into words and its link placeholders', () => {
    expect(splitLinks('Read {privacyPolicy} and {imprint}')).toEqual([
      { text: 'Read ' },
      { link: 'privacyPolicy' },
      { text: ' and ' },
      { link: 'imprint' },
    ])
  })
})
