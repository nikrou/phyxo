/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { sortedByLabel } from './choices'
import { groupsCache, usersCache } from './collection-cache'
import { checkedValue, findAll, setVisible } from './dom'
import { enhanceSelect, findSelects } from './selects'

export function initAlbumPermissions(): void {
  const { groupsCache: groupsState, usersCache: usersState } =
    window.phyxo ?? {}
  if (groupsState === undefined || usersState === undefined) {
    return
  }

  const groupSelects = findSelects('groups')
  if (groupSelects.length > 0) {
    groupsCache(groupsState)
      .get()
      .then((groups) => {
        const choices = sortedByLabel(
          groups.map(({ id, name }) => ({ id, label: name }))
        )
        groupSelects.forEach((select) => enhanceSelect(select, choices))
      })
  }

  usersCache(usersState)
    .get()
    .then((users) => {
      const choices = sortedByLabel(
        users.map(({ id, username }) => ({ id, label: username }))
      )
      findSelects('users').forEach((select) => enhanceSelect(select, choices))
    })

  const showStatusOptions = () =>
    setVisible(
      '#privateOptions, #applytoSubAction',
      checkedValue('status') === 'private'
    )

  showStatusOptions()
  findAll('input[name="status"]').forEach((input) =>
    input.addEventListener('change', showStatusOptions)
  )
}
