/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import SlimSelect from 'slim-select'

import {
  type Choice,
  parsePreselected,
  selectOptions,
  sortedByLabel,
} from './choices'
import { type CollectionCache, tagsCache } from './collection-cache'
import type { CachedAlbum } from './albums-api'
import { findAll } from './dom'
import { message } from './page-config'

const enhancedSelects = new WeakMap<HTMLSelectElement, SlimSelect>()

export function enhanceSelect(
  select: HTMLSelectElement,
  choices: Choice[],
  fallback: string | undefined = select.dataset.default
): void {
  const { create, value } = select.dataset
  const container = select.closest<HTMLElement>('.modal')

  enhancedSelects.set(
    select,
    new SlimSelect({
      select,
      data: selectOptions(choices, {
        preselected: parsePreselected(value),
        fallback,
        multiple: select.multiple,
      }),
      settings: {
        placeholderText: select.getAttribute('placeholder') ?? '',
        searchPlaceholder: message('select_search'),
        searchText: message('select_no_result'),
        ariaLabel: select.labels?.[0]?.textContent?.trim() || select.name,
        closeOnSelect: !select.multiple,
        hideSelected: select.multiple,
        // a modal keeps the focus: the search field must be inside
        contentLocation: container,
      },
      events:
        create === undefined ? {} : { addable: (text) => text.trim() || false },
    })
  )
}

export function insertChoice(
  select: HTMLSelectElement,
  { id, label }: Choice,
  previousId: string | null
): void {
  const slim = enhancedSelects.get(select)
  if (slim === undefined) {
    return
  }

  const options = slim.store.getDataOptions()
  const previous = options.findIndex(({ value }) => value === previousId)
  slim.setData(
    options.toSpliced(previous + 1, 0, {
      ...options[0]!,
      id: `choice-${id}`,
      value: String(id),
      text: label,
      html: '',
      selected: false,
      mandatory: false,
    })
  )
}

export function selectChoice(select: HTMLSelectElement, id: string): void {
  enhancedSelects.get(select)?.setSelected(id)
}

export function findSelects(type: string): HTMLSelectElement[] {
  return findAll<HTMLSelectElement>(`select[data-selectize="${type}"]`)
}

export async function enhanceAlbumSelects(
  selects: HTMLSelectElement[],
  cache: CollectionCache<CachedAlbum>,
  toChoices: (
    albums: CachedAlbum[],
    select: HTMLSelectElement
  ) => Choice[] = albumChoices
): Promise<void> {
  const albums = await cache.get()
  selects.forEach((select) => enhanceSelect(select, toChoices(albums, select)))
}

export function albumChoices(albums: CachedAlbum[]): Choice[] {
  return albums.map(({ id, fullname }) => ({ id, label: fullname }))
}

export const NO_ALBUM: Choice = { id: 0, label: '------------' }

export async function enhanceTagSelects(): Promise<void> {
  const state = window.phyxo?.tagsCache
  const selects = findSelects('tags')
  if (state === undefined || selects.length === 0) {
    return
  }

  const tags = await tagsCache(state).get()
  const choices = sortedByLabel(
    tags.map(({ id, name }) => ({ id, label: name }))
  )
  selects.forEach((select) => {
    // some lists are already limited by the server
    const ownChoices = [...select.options].map(({ value, text }) => ({
      id: value,
      label: text,
    }))
    enhanceSelect(select, ownChoices.length > 0 ? ownChoices : choices)
  })
}
