/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { describe, expect, it } from 'vitest'

import { parsePreselected, selectOptions } from './choices'

const choices = [
  { id: 1, label: 'Travels' },
  { id: 2, label: 'Family' },
]
const selectedValues = (options: ReturnType<typeof selectOptions>) =>
  options.filter(({ selected }) => selected).map(({ value }) => value)

describe('parsePreselected', () => {
  it('reads ids and tags', () => {
    expect(parsePreselected('[1,2]')).toEqual([{ id: '1' }, { id: '2' }])
    expect(parsePreselected('3')).toEqual([{ id: '3' }])
    expect(parsePreselected('[{"id":"~~4~~","name":"sea"}]')).toEqual([
      { id: '~~4~~', name: 'sea' },
    ])
  })

  it('reads an empty selection', () => {
    expect(parsePreselected(undefined)).toEqual([])
    expect(parsePreselected('')).toEqual([])
    expect(parsePreselected('null')).toEqual([])
    expect(parsePreselected('[]')).toEqual([])
  })
})

describe('selectOptions', () => {
  it('selects the preselected choices', () => {
    const options = selectOptions(choices, { preselected: [{ id: '2' }] })

    expect(selectedValues(options)).toEqual(['2'])
  })

  it('keeps a preselected tag that the cached list does not have', () => {
    const options = selectOptions(choices, {
      preselected: [{ id: '~~9~~', name: 'sea' }],
      multiple: true,
    })

    expect(options.at(-1)).toMatchObject({ value: '~~9~~', text: 'sea' })
    expect(selectedValues(options)).toEqual(['~~9~~'])
  })

  it('selects the fallback only when nothing else is selected', () => {
    expect(
      selectedValues(selectOptions(choices, { fallback: 'first' }))
    ).toEqual(['1'])
    expect(
      selectedValues(
        selectOptions(choices, { preselected: [{ id: '2' }], fallback: '1' })
      )
    ).toEqual(['2'])
    // the preselected album does not exist any more
    expect(
      selectedValues(
        selectOptions(choices, {
          preselected: [{ id: '7' }],
          fallback: 'first',
        })
      )
    ).toEqual(['1'])
  })

  it('prevents the removal of the fallback from a multiple select', () => {
    const options = selectOptions(choices, {
      preselected: [{ id: '1' }, { id: '2' }],
      fallback: '1',
      multiple: true,
    })

    expect(options.map(({ mandatory }) => mandatory)).toEqual([true, false])
  })
})
