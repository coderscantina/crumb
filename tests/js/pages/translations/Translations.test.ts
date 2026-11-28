import { flushPromises } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import { api } from '~/api'
import Index from '~/pages/translations/Index.vue'
import Show from '~/pages/translations/Show.vue'

import { mountWithQuery } from '../../support/harness'

vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => ({ params: { locale: 'fr' }, query: {} }),
}))

const entry = (
  path: string,
  text: string,
  state: App.Enums.TranslationState,
  stale = false
): App.Data.TranslationEntryData => ({
  path,
  de: `de ${path}`,
  en: `en ${path}`,
  text,
  state,
  stale,
})

describe('Translations', () => {
  it('lists the sources and where each translation stands', () => {
    const { wrapper } = mountWithQuery(Index, {
      seed: [
        [
          ['translations'],
          [
            {
              locale: 'de',
              source: true,
              reviewed: false,
              texts: 35,
              drafts: 0,
              checked: 0,
              stale: 0,
            },
            {
              locale: 'fr',
              source: false,
              reviewed: false,
              texts: 35,
              drafts: 33,
              checked: 1,
              stale: 1,
            },
          ],
        ],
      ],
    })

    expect(wrapper.text()).toContain('German')
    expect(wrapper.text()).toContain('Source')
    expect(wrapper.text()).toContain('1 stale')
    expect(wrapper.text()).toContain('33 AI drafts')
    expect(wrapper.text()).toContain('Not reviewed by a lawyer')
    wrapper.unmount()
  })

  it('shows texts still to check and saves only the ticked ones as checked', async () => {
    const data: App.Data.TranslationData = {
      locale: 'fr',
      reviewed: false,
      editable: true,
      entries: [
        entry('banner.title', 'Paramètres', 'checked'),
        entry('banner.rejectAll', 'Tout refuser', 'ai-draft', true),
        entry('banner.acceptAll', 'Tout accepter', 'ai-draft'),
      ],
    }
    const check = vi.spyOn(api.translations, 'check').mockResolvedValue(data)
    const target = document.createElement('div')
    target.id = 'app-page-actions'
    document.body.append(target)
    const { wrapper } = mountWithQuery(Show, { seed: [[['translations', 'fr'], data]] })
    await flushPromises()

    expect(wrapper.text()).not.toContain('Paramètres')
    expect(wrapper.text()).toContain('Stale')
    await wrapper.get('input[id="text-banner.rejectAll"]').setValue('Refuser tout')
    const save = [...target.querySelectorAll('button')].find((button) =>
      button.textContent?.includes('Save checked texts')
    )
    save?.click()
    await flushPromises()

    expect(check).toHaveBeenCalledWith('fr', { 'banner.rejectAll': 'Refuser tout' })
    wrapper.unmount()
    target.remove()
  })
})
