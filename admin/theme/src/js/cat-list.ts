/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import Sortable from 'sortablejs'

import { find, findAll } from './dom'

export function initAlbumsOrder(): void {
  const list = find('.albums')
  if (list === null) {
    return
  }

  Sortable.create(list, {
    animation: 150,
    filter: 'a, button',
    preventOnFilter: false,
    onUpdate: () => {
      findAll<HTMLInputElement>('input[name^="catOrd["]', list).forEach(
        (rank, index) => {
          rank.value = String(index)
        }
      )
      find('#manualOrder')?.classList.add('show')
    },
  })
}
