/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { find, findAll } from './dom'

export function initExtensionDetails(): void {
  findAll('.extensions .collapse').forEach((details) => {
    const setExpanded = (expanded: boolean) => {
      const icon = find('i', details.parentElement ?? details)
      icon?.classList.toggle('fa-minus-square-o', expanded)
      icon?.classList.toggle('fa-plus-square-o', !expanded)
    }

    details.addEventListener('show.bs.collapse', () => setExpanded(true))
    details.addEventListener('hidden.bs.collapse', () => setExpanded(false))
  })
}
