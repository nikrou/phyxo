/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { expect, it } from 'vitest'

import { closestIndex } from './range-pair'

it('finds the position of the closest value', () => {
  const values = [10, 20, 40]

  expect(closestIndex(values, 20)).toBe(1)
  expect(closestIndex(values, 33)).toBe(2)
  expect(closestIndex(values, 1000)).toBe(2)
  expect(closestIndex(values, 0)).toBe(0)
})
