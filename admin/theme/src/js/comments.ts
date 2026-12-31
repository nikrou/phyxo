/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { bindSelectionButtons, findAll, toggleCheckboxFromCell } from './dom'

export function initComments(): void {
  findAll('.checkComment').forEach(toggleCheckboxFromCell)

  const checkboxes = findAll<HTMLInputElement>('.checkComment input')
  const highlightSelected = () =>
    checkboxes.forEach((checkbox) =>
      checkbox
        .closest('tr')
        ?.classList.toggle('selectedComment', checkbox.checked)
    )

  checkboxes.forEach((checkbox) =>
    checkbox.addEventListener('change', highlightSelected)
  )
  bindSelectionButtons(
    {
      all: '#commentSelectAll',
      none: '#commentSelectNone',
      invert: '#commentSelectInvert',
    },
    checkboxes,
    highlightSelected
  )
}
