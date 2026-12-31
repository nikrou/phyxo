/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import DataTable from 'datatables.net-bs5'

import { find } from './dom'

export function initPluginsList(): void {
  const table = find('#plugins-list')
  if (table !== null) {
    new DataTable(table, { language: window.plugins_list_config?.language })
  }
}
