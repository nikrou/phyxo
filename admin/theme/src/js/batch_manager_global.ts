/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { sprintf } from 'sprintf-js'

import { initAddAlbum } from './add_album'
import { adminApiClient } from './api-client'
import { albumsCache } from './collection-cache'
import { generateMissingDerivatives } from './derivatives-api'
import {
  bindSelectionButtons,
  fieldValue,
  find,
  findAll,
  isChecked,
  onClick,
  setVisible,
} from './dom'
import { message } from './page-config'
import { initRangePair } from './range-pair'
import { albumChoices, enhanceAlbumSelects, findSelects } from './selects'

const MANY_FILES = 500

function initAlbumSelects(): void {
  const state = window.phyxo?.categoriesCache
  if (state === undefined) {
    return
  }

  const cache = albumsCache(state)
  const associatedAlbums = new Set(
    [...(window.associated_categories ?? [])].map(Number)
  )
  enhanceAlbumSelects(findSelects('categories'), cache, (albums, select) =>
    albumChoices(
      select.name === 'dissociate'
        ? albums.filter(({ id }) => associatedAlbums.has(id))
        : albums
    )
  )
  initAddAlbum(cache)
}

function setFilterActive(filter: string, active: boolean): void {
  setVisible(find(`#${filter}`), active)

  const useFilter = find<HTMLInputElement>(`input[name="${filter}_use"]`)
  if (useFilter !== null) {
    useFilter.checked = active
  }

  const option = find<HTMLOptionElement>(`#addFilter option[value="${filter}"]`)
  if (option !== null) {
    option.disabled = active
  }
}

function initFilters(): void {
  const filterSelect = find<HTMLSelectElement>('#addFilter')
  filterSelect?.addEventListener('change', () => {
    setFilterActive(filterSelect.value, true)
    filterSelect.value = '-1'
  })

  onClick('.removeFilter', (button) => {
    const filter = button.closest('li')
    if (filter !== null) {
      setFilterActive(filter.id, false)
    }
  })
  onClick('#removeFilters', () =>
    findAll('#filterList > li').forEach(({ id }) => setFilterActive(id, false))
  )

  const prefilterSelect = find<HTMLSelectElement>(
    'select[name="filter_prefilter"]'
  )
  prefilterSelect?.addEventListener('change', () => {
    setVisible('#empty_caddie', prefilterSelect.value === 'caddie')
    setVisible('#duplicates_options', prefilterSelect.value === 'duplicates')
  })

  findAll('[data-slider]').forEach((root) => {
    const config =
      window.sliders?.[root.dataset.slider as keyof typeof window.sliders]
    if (config !== undefined) {
      initRangePair(root, config)
    }
  })
}

function initSelection(): { selectedIds: () => number[] } {
  const wholeSet = find<HTMLInputElement>('input[name="setSelected"]')
  const checkboxes = findAll<HTMLInputElement>(
    '.thumbnails input[name="selection[]"]'
  )
  const setSize = window.nb_thumbs_set ?? 0

  const selectedIds = () =>
    wholeSet?.checked
      ? (window.all_elements ?? [])
      : checkboxes
          .filter(({ checked }) => checked)
          .map(({ value }) => Number(value))

  const showSelection = () => {
    const selected = wholeSet?.checked ? setSize : selectedIds().length

    checkboxes.forEach((checkbox) =>
      checkbox.parentElement
        ?.querySelector('.wrapper-thumbnail')
        ?.classList.toggle('thumbSelected', checkbox.checked)
    )
    setVisible('#permitAction', selected > 0)
    setVisible('#forbidAction', selected === 0)

    const details = find('#applyOnDetails')
    if (details !== null) {
      details.textContent = sprintf(message('apply_on_details'), selected)
    }

    const summary = find('#selectedMessage')
    if (summary !== null) {
      summary.textContent =
        selected === 0
          ? sprintf(message('none_selected'), setSize)
          : selected === setSize
            ? sprintf(message('all_selected'), setSize)
            : sprintf(message('some_selected'), selected, setSize)
    }
  }

  const setWholeSet = (checked: boolean) => {
    if (wholeSet !== null) {
      wholeSet.checked = checked
    }
  }

  let lastClicked = 0
  let shiftKey = false
  checkboxes.forEach((checkbox, index) => {
    // a click on the label becomes a second click on the checkbox, without the key in some browsers
    checkbox.closest('label')?.addEventListener('click', (event) => {
      if (event.target !== checkbox) {
        shiftKey = event.shiftKey
      }
    })
    checkbox.addEventListener('click', (event) => {
      shiftKey ||= event.shiftKey
    })
    checkbox.addEventListener('change', () => {
      if (shiftKey) {
        const [first, last] = [lastClicked, index].toSorted((a, b) => a - b)
        checkboxes.slice(first, last! + 1).forEach((other) => {
          other.checked = checkbox.checked
        })
      }
      lastClicked = index
      shiftKey = false
      setWholeSet(false)
      showSelection()
    })
  })

  bindSelectionButtons(
    { all: '#selectAll', none: '#selectNone', invert: '#selectInvert' },
    checkboxes,
    () => {
      setWholeSet(false)
      showSelection()
    }
  )
  onClick('#selectSet', () => {
    checkboxes.forEach((checkbox) => {
      checkbox.checked = true
    })
    setWholeSet(true)
    showSelection()
  })

  showSelection()

  return { selectedIds }
}

function hideWhenChecked(checkboxName: string, target: string): void {
  const checkbox = find<HTMLInputElement>(`input[name="${checkboxName}"]`)
  checkbox?.addEventListener('change', () =>
    setVisible(target, !checkbox.checked)
  )
}

function checkedSizes(action: string): string[] {
  return findAll<HTMLInputElement>(`#action_${action} input:checked`).map(
    ({ value }) => value
  )
}

async function generateDerivatives(
  imageIds: number[],
  submit: () => void
): Promise<void> {
  const progressBar = find<HTMLProgressElement>('#progressBar')
  const setCount = (name: string, count: number) => {
    const field = find<HTMLInputElement>(`input[name="${name}"]`)
    if (field !== null) {
      field.value = String(count)
    }
  }
  const showForm = (visible: boolean) => {
    setVisible('#applyActionBlock, select[name="selectAction"]', visible)
    setVisible('#regenerationMsg', !visible)
  }

  showForm(false)
  try {
    const { succeeded, failed } = await generateMissingDerivatives(
      adminApiClient(),
      imageIds,
      checkedSizes('generate_derivatives'),
      async (url) => {
        try {
          return (await fetch(url)).ok
        } catch {
          return false
        }
      },
      (progress) => {
        if (progressBar !== null) {
          progressBar.max = Math.max(progress.total, 1)
          progressBar.value = progress.succeeded + progress.failed
        }
      }
    )
    setCount('regenerateSuccess', succeeded)
    setCount('regenerateError', failed)
    submit()
  } catch (error) {
    showForm(true)
    window.alert(error instanceof Error ? error.message : String(error))
  }
}

function initActions(selectedIds: () => number[]): void {
  const actionSelect = find<HTMLSelectElement>('select[name="selectAction"]')
  const applyButton = find<HTMLInputElement>('#applyAction')
  if (actionSelect === null || applyButton === null) {
    return
  }

  const showAction = () => {
    setVisible('[id^="action_"]', false)
    setVisible(find(`#action_${actionSelect.value}`), true)
    setVisible('#applyActionBlock', actionSelect.value !== '-1')
  }
  showAction()
  actionSelect.addEventListener('change', showAction)

  applyButton.addEventListener('click', (event) => {
    const action = fieldValue('selectAction')

    if (action === 'delete_derivatives') {
      const files = checkedSizes(action).length * selectedIds().length
      if (files > MANY_FILES && !window.confirm(message('areyousure'))) {
        event.preventDefault()
      }
    } else if (action === 'generate_derivatives') {
      event.preventDefault()
      generateDerivatives(selectedIds(), () =>
        applyButton.form?.requestSubmit(applyButton)
      )
    }
  })

  onClick('[data-check-all]', (button) => {
    const group = button.closest<HTMLElement>('[id^="action_"]')
    if (group !== null) {
      findAll<HTMLInputElement>('input[type="checkbox"]', group).forEach(
        (checkbox) => {
          checkbox.checked = button.dataset.checkAll === 'true'
        }
      )
    }
  })

  hideWhenChecked('remove_author', '#action_author input[name="author"]')
  hideWhenChecked('remove_title', '#action_title input[name="title"]')
  hideWhenChecked('remove_date_creation', '#set_date_creation')
}

export function initBatchManager(): void {
  if (find('#batchManagerGlobal') === null) {
    return
  }

  const { selectedIds } = initSelection()
  initFilters()
  initActions(selectedIds)
  initAlbumSelects()
}
