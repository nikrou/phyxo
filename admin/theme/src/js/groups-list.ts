/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { find, findAll, setVisible } from './dom'

export function initGroups(): void {
  const form = find<HTMLFormElement>('form[name="groups-action"]')
  const actionSelect = find<HTMLSelectElement>(
    'form[name="groups-action"] select[name="selectAction"]'
  )
  if (form === null || actionSelect === null) {
    return
  }

  const checkboxes = findAll<HTMLInputElement>('input.group_selection', form)

  const showSelection = () => {
    const selected = checkboxes.filter(({ checked }) => checked).length
    find('#permitAction')?.classList.toggle('d-none', selected === 0)
    find('#forbidAction')?.classList.toggle('d-none', selected > 0)
    setVisible('#two_to_select', selected < 2)
    setVisible('#two_atleast', selected >= 2)

    checkboxes.forEach((checkbox) =>
      findAll(`p[data-group_id="${checkbox.value}"]`).forEach((paragraph) =>
        paragraph.classList.toggle('d-none', !checkbox.checked)
      )
    )
  }

  const showAction = () => {
    const action = find(`#action_${actionSelect.value}`)
    setVisible('[id^="action_"]', false)
    setVisible(action, true)
    if (action?.dataset.action !== undefined) {
      form.action = action.dataset.action
    }
    find('#applyActionBlock')?.classList.toggle('d-none', action === null)
  }

  checkboxes.forEach((checkbox) =>
    checkbox.addEventListener('change', showSelection)
  )
  actionSelect.addEventListener('change', showAction)
  showSelection()
  showAction()
}
