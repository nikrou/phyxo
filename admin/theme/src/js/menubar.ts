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

import { find, findAll, setVisible } from './dom'

export function initMenubarOrder(): void {
  const list = find('.menuUl')
  if (list === null) {
    return
  }

  setVisible('.menuPos', false)
  Sortable.create(list, {
    animation: 150,
    filter: 'input',
    preventOnFilter: false,
  })

  findAll<HTMLInputElement>('input[name^="hide_"]', list).forEach((input) => {
    input.addEventListener('change', () => {
      input.closest('.menuLi')?.classList.toggle('menuLi_hidden', input.checked)
    })
  })

  find('#menuOrdering')?.addEventListener('submit', () => {
    findAll<HTMLInputElement>('input[name^="pos_"]', list).forEach(
      (position, index) => {
        position.value = String(index + 1)
      }
    )
  })
}
