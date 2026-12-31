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
import cropCases from '../../../../tests/fixtures/crop-cases.json'
import { croppedRect, edgesToRect, rectToEdges } from './crop-zone'
import type { Sizing } from './crop-zone'

const image = { width: 1000, height: 500 }

describe('crop zone', () => {
  it('converts the saved edges to a rectangle in pixels', () => {
    expect(edgesToRect({ l: 0.25, t: 0.5, r: 0.75, b: 1 }, image)).toEqual({
      x: 250,
      y: 250,
      w: 500,
      h: 250,
    })
  })

  it('converts a rectangle to the right and bottom edges, not to its size', () => {
    expect(rectToEdges({ x: 250, y: 250, w: 500, h: 250 }, image)).toEqual({
      l: 0.25,
      t: 0.5,
      r: 0.75,
      b: 1,
    })
  })
})

describe('preview of the photo sizes with crop', () => {
  const square: Sizing = {
    idealSize: [120, 120],
    minSize: [120, 120],
    maxCrop: 1,
  }

  it.each(cropCases)('$name', ({ size, edges, crop }) => {
    const [width = 0, height = 0] = size
    const [l = 0, t = 0, r = 0, b = 0] = edges ?? []
    const [x, y, w, h] = crop

    expect(
      croppedRect(
        { width, height },
        square,
        edges === null ? null : { l, t, r, b }
      )
    ).toEqual({ x, y, w, h })
  })

  it('does not crop a photo smaller than the size', () => {
    expect(croppedRect({ width: 100, height: 80 }, square, null)).toEqual({
      x: 0,
      y: 0,
      w: 100,
      h: 80,
    })
  })
})
