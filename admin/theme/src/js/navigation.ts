/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { findAll } from './dom'

export function initNavigation(): void {
  const activeLink = findAll<HTMLAnchorElement>('#sidebar a').find(
    (link) => link.getAttribute('href') === window.menuitem_active
  )
  activeLink?.setAttribute('aria-current', 'page')
  activeLink?.closest('.collapse')?.classList.add('show')

  findAll<HTMLAnchorElement>('a.externalLink').forEach((link) => {
    link.target = '_blank'
    link.rel = 'noopener'
  })
}
