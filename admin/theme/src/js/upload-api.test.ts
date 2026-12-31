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

import { formatSize } from './upload-api'

it('formats a file size with its unit', () => {
  const format = (size?: number) => formatSize(size, (key) => key)

  expect(format(500)).toBe('500 size_b')
  expect(format(2048)).toBe('2 size_kb')
  expect(format(1.5 * 1024 ** 2)).toBe('1.5 size_mb')
  expect(format(3 * 1024 ** 4)).toBe('3 size_tb')
  expect(format(undefined)).toBe('size_n_a')
})
