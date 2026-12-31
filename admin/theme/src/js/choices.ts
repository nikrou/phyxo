/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

export interface Choice {
  id: number | string
  label: string
}

interface Preselected {
  id: string
  name?: string
}

export interface SelectOption {
  value: string
  text: string
  selected: boolean
  mandatory: boolean
}

export interface ChoicesOptions {
  preselected?: Preselected[]
  // selected when nothing else is, and impossible to remove from a multiple select
  fallback?: string
  multiple?: boolean
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

/**
 * Reads data-value: an id, or a list of ids or of objects with an id.
 */
export function parsePreselected(json: string | undefined): Preselected[] {
  if (json === undefined || json === '') {
    return []
  }

  const value: unknown = JSON.parse(json)

  return (Array.isArray(value) ? value : [value])
    .filter((item) => item !== null && item !== '')
    .map((item) =>
      isRecord(item)
        ? {
            id: String(item.id),
            ...(typeof item.name === 'string' ? { name: item.name } : {}),
          }
        : { id: String(item) }
    )
}

export function sortedByLabel(choices: Choice[]): Choice[] {
  return choices.toSorted((a, b) => a.label.localeCompare(b.label))
}

export function selectOptions(
  choices: Choice[],
  { preselected = [], fallback, multiple = false }: ChoicesOptions = {}
): SelectOption[] {
  const known = new Set(choices.map((choice) => String(choice.id)))
  // the cached list may be older than the page: a selected item must not disappear when the form is saved
  const missing = preselected.flatMap(({ id, name }) =>
    !known.has(id) && name !== undefined ? [{ id, label: name }] : []
  )
  const all = [...choices, ...missing]

  const fallbackId =
    fallback === 'first' ? String(all[0]?.id ?? '') : (fallback ?? '')
  const selected = new Set(
    preselected
      .map(({ id }) => id)
      .filter((id) => all.some((choice) => String(choice.id) === id))
  )
  if (selected.size === 0 && fallbackId !== '') {
    selected.add(fallbackId)
  }

  return all.map((choice) => {
    const value = String(choice.id)

    return {
      value,
      text: choice.label,
      selected: selected.has(value),
      mandatory: multiple && value === fallbackId,
    }
  })
}
