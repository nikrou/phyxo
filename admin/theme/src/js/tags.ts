/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import {
  bindSelectionButtons,
  find,
  findAll,
  setVisible,
  toggleCheckboxFromCell,
} from './dom'

interface SelectedTag {
  id: string
  name: string
}

function tagRows(template: HTMLTemplateElement, tags: SelectedTag[]): Node[] {
  return tags.map(({ id, name }, index) => {
    const row = document.importNode(template.content, true)

    findAll('[data-tag="name"]', row).forEach((element) => {
      element.textContent = name
    })
    findAll<HTMLInputElement>('input[data-name-prefix]', row).forEach(
      (input) => {
        input.name = `${input.dataset.namePrefix}${id}`
        input.value = name
      }
    )
    findAll<HTMLInputElement>('input[type="radio"]', row).forEach((input) => {
      input.name = 'destination_tag'
      input.value = id
      input.checked = index === 0
    })

    return row
  })
}

function initTagsActions(): void {
  const actionSelect = find<HTMLSelectElement>('#selectAction select')
  if (actionSelect === null) {
    return
  }

  const checkboxes = findAll<HTMLInputElement>('.checktag input')
  const selectedTags = () =>
    checkboxes
      .filter(({ checked }) => checked)
      .map(({ value, dataset }) => ({ id: value, name: dataset.name ?? '' }))

  const markDeletedTags = () =>
    findAll<HTMLInputElement>('#mergeHtml input[type="radio"]').forEach(
      (input) =>
        find('.text-danger', input.closest('label') ?? input)?.classList.toggle(
          'd-none',
          input.checked
        )
    )

  const showAction = () => {
    const tags = selectedTags()
    const action = tags.length === 0 ? '' : actionSelect.value

    findAll('#actions .action').forEach((element) =>
      element.classList.toggle('d-none', element.id !== `action-${action}`)
    )

    const template = find<HTMLTemplateElement>(
      `template[data-action="${action}"]`
    )
    if (template !== null) {
      find(`#${action}Html`)?.replaceChildren(...tagRows(template, tags))
      markDeletedTags()
    }
  }

  const showSelection = () => {
    const tags = selectedTags()
    checkboxes.forEach((checkbox) =>
      checkbox.closest('.tag')?.classList.toggle('selected', checkbox.checked)
    )
    if (tags.length === 0) {
      actionSelect.value = ''
    }
    setVisible('#no-tag-selected', tags.length === 0)
    findAll('#applyAction, #selectAction').forEach((element) =>
      element.classList.toggle('d-none', tags.length === 0)
    )
    showAction()
  }

  checkboxes.forEach((checkbox) =>
    checkbox.addEventListener('change', showSelection)
  )
  bindSelectionButtons(
    {
      all: '#tagSelectAll',
      none: '#tagSelectNone',
      invert: '#tagSelectInvert',
    },
    checkboxes,
    showSelection
  )
  actionSelect.addEventListener('change', showAction)
  find('#mergeHtml')?.addEventListener('change', markDeletedTags)
}

function initPendingTags(): void {
  const cells = findAll('#pending-tags .check')
  cells.forEach(toggleCheckboxFromCell)

  const checkboxes = findAll<HTMLInputElement>('#pending-tags .check input')
  const highlightSelected = () =>
    checkboxes.forEach((checkbox) =>
      checkbox.closest('tr')?.classList.toggle('selected', checkbox.checked)
    )

  checkboxes.forEach((checkbox) =>
    checkbox.addEventListener('change', highlightSelected)
  )
  bindSelectionButtons(
    {
      all: '#pending-tags .select.all',
      none: '#pending-tags .select.none',
      invert: '#pending-tags .select.invert',
    },
    checkboxes,
    highlightSelected
  )
}

export function initTags(): void {
  initTagsActions()
  initPendingTags()
}
