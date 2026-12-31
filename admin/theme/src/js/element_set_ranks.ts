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

import { checkedValue, find, findAll, setVisible } from './dom'

export function initPhotosOrder(): void {
  const showOrderOptions = () =>
    setVisible(
      '#image_order_user_define_options',
      checkedValue('image_order_choice') === 'user_define'
    )

  showOrderOptions()
  findAll('input[name="image_order_choice"]').forEach((input) =>
    input.addEventListener('change', showOrderOptions)
  )

  const list = find('ul.sort-order')
  if (list === null) {
    return
  }

  Sortable.create(list, {
    animation: 150,
    onUpdate: () => {
      findAll<HTMLInputElement>('input[name^="rank_of_image"]', list).forEach(
        (rank, index) => {
          rank.value = String((index + 1) * 10)
        }
      )

      const manualOrder = find<HTMLInputElement>('#image_order_rank')
      if (manualOrder !== null) {
        manualOrder.checked = true
      }
      showOrderOptions()
    },
  })
}
