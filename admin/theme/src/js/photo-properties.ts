/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { albumsCache } from './collection-cache'
import { find } from './dom'
import { enhanceAlbumSelects, findSelects } from './selects'

export function initPhotoProperties(): void {
  const state = window.phyxo?.categoriesCache
  if (state === undefined || find('#catModify') === null) {
    return
  }

  enhanceAlbumSelects(findSelects('categories'), albumsCache(state))
}
