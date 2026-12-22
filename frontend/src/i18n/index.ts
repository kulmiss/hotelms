import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import en from './locales/en.json'

/**
 * Languages (owner, 14 Nov 2026): English (default) and Amharic. Amharic is a separate download,
 * loaded only when someone uses it, so English stays as fast as before.
 */
export const LANGUAGES = ['en', 'am'] as const
export type Language = (typeof LANGUAGES)[number]
const KEY = 'hotelms.lang'

function remembered(): Language {
  try {
    // A link from the public website carries ?lang=am (it sets no cookie): that comes first.
    const asked = new URLSearchParams(window.location.search).get('lang')
    if (asked === 'am' || asked === 'en') return asked
    return localStorage.getItem(KEY) === 'am' ? 'am' : 'en'
  } catch {
    return 'en'
  }
}

void i18n.use(initReactI18next).init({
  resources: { en: { translation: en } },
  lng: 'en',
  fallbackLng: 'en', // a string not translated yet shows in English
  interpolation: { escapeValue: false },
})

let amLoaded = false
const guides = new Map<Language, Promise<void>>()

/**
 * Staff guides (Help → How to use) are long texts under the key "guide", in their own files.
 * Only the Help page needs them, so they are downloaded when it opens (English always, as the fallback).
 */
export function loadGuide(lang: string = i18n.language): Promise<void> {
  const load = (l: Language) => {
    let p = guides.get(l)
    if (!p) {
      p = (l === 'am' ? import('./locales/am.guide.json') : import('./locales/en.guide.json')).then((g) => {
        i18n.addResourceBundle(l, 'translation', { guide: g.default }, true, true)
      })
      guides.set(l, p)
    }
    return p
  }
  return lang === 'am' ? Promise.all([load('en'), load('am')]).then(() => undefined) : load('en')
}

/** Switch the interface language (downloads Amharic the first time) and remember it on this device. */
export async function setLanguage(lang: string | null | undefined): Promise<void> {
  const next: Language = lang === 'am' ? 'am' : 'en'
  if (next === 'am' && !amLoaded) {
    const am = await import('./locales/am.json')
    i18n.addResourceBundle('am', 'translation', am.default, true, true)
    amLoaded = true
  }
  try {
    localStorage.setItem(KEY, next)
  } catch {
    /* private mode: just not remembered */
  }
  document.documentElement.lang = next
  if (i18n.language !== next) await i18n.changeLanguage(next)
}

// The link's or the last language used on this device, until /me says otherwise.
const first = remembered()
if (first === 'am' || new URLSearchParams(window.location.search).has('lang')) void setLanguage(first)

export default i18n
