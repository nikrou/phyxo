/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import type { Config } from 'datatables.net'

import type { CollectionState } from './collection-cache'
import type { Edges } from './crop-zone'
import type { RangeConfig } from './range-pair'

type SliderName = 'widths' | 'heights' | 'ratios' | 'filesizes'

export interface UsersListConfig {
  language: Config['language']
  statusLabels: Record<string, string>
  levelLabels: Record<string, string>
  groupNames: Record<string, string>
  // addresses of the pages of the user placeholderId
  placeholderId: number
  editUrl: string
  permissionsUrl: string
}

// set by the inline scripts of the templates
declare global {
  interface Window {
    phyxo?: {
      categoriesCache?: CollectionState
      tagsCache?: CollectionState
      groupsCache?: CollectionState
      usersCache?: CollectionState
      cat_id?: string
      coi?: Edges
      uploader_id?: string
    }
    phyxo_msg?: Record<string, string | undefined>
    menuitem_active?: string

    sliders?: Record<SliderName, RangeConfig>
    nb_thumbs_set?: number
    all_elements?: number[]
    associated_categories?: (number | string)[] | ''

    plugins_list_config?: { language: Config['language'] }
    users_list_config?: UsersListConfig
  }
}

export function message(key: string): string {
  return window.phyxo_msg?.[key] ?? key
}
