/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { sprintf } from 'sprintf-js'

import { find, findAll } from './dom'

export interface RangeConfig {
  values: number[]
  selected: { min: number; max: number }
  text: string
}

export function closestIndex(values: number[], value: number): number {
  return values.reduce(
    (closest, candidate, index) =>
      Math.abs(candidate - value) < Math.abs(values[closest]! - value)
        ? index
        : closest,
    0
  )
}

/**
 * Two range inputs that move over the positions of a list of values, and write the chosen values in hidden fields.
 */
export function initRangePair(
  root: HTMLElement,
  { values, selected, text }: RangeConfig
): void {
  const min = find<HTMLInputElement>('[data-range="min"]', root)
  const max = find<HTMLInputElement>('[data-range="max"]', root)
  const info = find('.slider-info', root)
  if (min === null || max === null || values.length === 0) {
    return
  }

  const outputs = {
    min: find<HTMLInputElement>('[data-input="min"]', root),
    max: find<HTMLInputElement>('[data-input="max"]', root),
  }

  const show = () => {
    const chosen = {
      min: values[min.valueAsNumber]!,
      max: values[max.valueAsNumber]!,
    }
    const label = sprintf(text, chosen.min, chosen.max)
    if (info !== null) {
      info.textContent = label
    }
    min.setAttribute('aria-valuetext', String(chosen.min))
    max.setAttribute('aria-valuetext', String(chosen.max))

    return chosen
  }

  const move = (from: number, to: number) => {
    min.valueAsNumber = closestIndex(values, from)
    max.valueAsNumber = closestIndex(values, to)
  }

  const save = () => {
    const chosen = show()
    if (outputs.min !== null && outputs.max !== null) {
      outputs.min.value = String(chosen.min)
      outputs.max.value = String(chosen.max)
    }
  }

  ;[min, max].forEach((input) => {
    input.min = '0'
    input.max = String(values.length - 1)
  })
  move(selected.min, selected.max)
  show()

  min.addEventListener('input', () => {
    max.valueAsNumber = Math.max(min.valueAsNumber, max.valueAsNumber)
    save()
  })
  max.addEventListener('input', () => {
    min.valueAsNumber = Math.min(min.valueAsNumber, max.valueAsNumber)
    save()
  })

  findAll('.slider-choice', root).forEach((choice) => {
    choice.addEventListener('click', () => {
      move(Number(choice.dataset.min), Number(choice.dataset.max))
      save()
    })
  })
}

/**
 * A range input that moves over the positions of a list of values.
 */
export function initSteppedRange(
  input: HTMLInputElement,
  values: number[],
  info: HTMLElement | null,
  text: string
): () => number {
  const initial = Number(input.getAttribute('value'))
  input.min = '0'
  input.max = String(values.length - 1)
  input.valueAsNumber = closestIndex(values, initial)

  const value = () => values[input.valueAsNumber]!
  const show = () => {
    const label = sprintf(text, value())
    input.setAttribute('aria-valuetext', label)
    if (info !== null) {
      info.textContent = label
    }
  }
  show()
  input.addEventListener('input', show)

  return value
}
