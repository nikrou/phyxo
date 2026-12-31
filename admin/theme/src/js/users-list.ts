/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { Modal } from 'bootstrap'
import DataTable, { type Api, type Config } from 'datatables.net-bs5'
import 'datatables.net-select-bs5'
import { sprintf } from 'sprintf-js'

import { adminApiClient } from './api-client'
import { find, findAll, onClick, setVisible } from './dom'
import { message, type UsersListConfig } from './page-config'
import { initSteppedRange } from './range-pair'
import {
  type AdminUser,
  bulkActionFromField,
  failureMessages,
  matchesFilters,
  UsersApi,
} from './users-api'

const RECENT_PERIODS = [
  0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 25,
  30, 40, 50, 60, 80, 99,
]

const PHOTOS_PER_PAGE = [
  1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22,
  23, 24, 25, 26, 27, 28, 29, 30, 35, 40, 45, 50, 60, 70, 80, 90, 100, 200, 300,
  500, 999,
]

const PAGE_LENGTHS = [10, 25, 50, 100]
const MAX_NAMES_SHOWN = 10
const LABELLED_COLUMNS = [4, 5]

function formatDate(date: string): string {
  return new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
    dateStyle: 'long',
  }).format(new Date(date))
}

function showMessages(type: 'info' | 'danger', messages: string[]): void {
  const alert = find('.users-messages')
  if (alert === null) {
    return
  }

  alert.classList.toggle('alert-info', type === 'info')
  alert.classList.toggle('alert-danger', type === 'danger')
  alert.replaceChildren(
    ...messages.map((text) => {
      const paragraph = document.createElement('p')
      paragraph.textContent = text

      return paragraph
    })
  )
  setVisible(alert, messages.length > 0)
}

function textElement(
  tag: 'a' | 'span',
  text: string,
  className = ''
): HTMLElement {
  const element = document.createElement(tag)
  element.textContent = text
  element.className = className

  return element
}

function countLabel(count: number): string {
  if (count === 0) {
    return message('no_users')
  }

  return count === 1 ? message('one_user') : sprintf(message('n_users'), count)
}

function selectionLabel(count: number): string {
  return count === 1
    ? message('one_user_selected')
    : sprintf(message('n_users_selected'), count)
}

function userPage(url: string, config: UsersListConfig, user: AdminUser) {
  return url.replace(String(config.placeholderId), String(user.id))
}

function nameCell(user: AdminUser, config: UsersListConfig): HTMLElement {
  const cell = document.createElement('div')
  const link = textElement('a', user.username, 'user-name')
  link.setAttribute('href', userPage(config.editUrl, config, user))
  cell.append(link)
  if (user.registrationDate !== null) {
    cell.append(
      textElement(
        'span',
        sprintf(message('registered_on'), formatDate(user.registrationDate)),
        'user-registration'
      )
    )
  }

  return cell
}

function actionsCell(user: AdminUser, config: UsersListConfig): HTMLElement {
  const template = find<HTMLTemplateElement>('#user-actions')!
  const actions = (template.content.cloneNode(true) as DocumentFragment)
    .firstElementChild as HTMLElement
  find('.row-actions', actions)?.setAttribute(
    'aria-label',
    sprintf(message('actions_for_user'), user.username)
  )
  find('[data-page="edit"]', actions)?.setAttribute(
    'href',
    userPage(config.editUrl, config, user)
  )
  find('[data-page="permissions"]', actions)?.setAttribute(
    'href',
    userPage(config.permissionsUrl, config, user)
  )

  return actions
}

function columns(config: UsersListConfig): Config['columns'] {
  const statusLabel = (status: string) => config.statusLabels[status] ?? status
  const groupNames = (user: AdminUser) =>
    user.groupIds.map((id) => config.groupNames[id] ?? String(id)).join(', ')

  return [
    { data: null, orderable: false, render: DataTable.render.select() },
    {
      data: 'username',
      render: (username: string, type: string, user: AdminUser) =>
        type === 'display' ? nameCell(user, config) : username,
    },
    {
      data: 'status',
      render: (status: string, type: string) =>
        type === 'display'
          ? textElement(
              'span',
              statusLabel(status),
              `status-badge status-${status}`
            )
          : statusLabel(status),
    },
    {
      data: 'email',
      render: (email: string | null, type: string) =>
        type === 'display'
          ? textElement(
              'span',
              email || message('no_email'),
              email ? '' : 'no-value'
            )
          : (email ?? ''),
    },
    {
      data: null,
      render: (_data: unknown, type: string, user: AdminUser) => {
        const names = groupNames(user)

        return type === 'display'
          ? textElement(
              'span',
              names || message('no_group'),
              names ? '' : 'no-value'
            )
          : names
      },
    },
    {
      data: 'level',
      // DataTables aligns the numbers to the right
      type: 'string',
      render: (level: number, type: string) =>
        type === 'display'
          ? textElement('span', config.levelLabels[level] ?? '')
          : level,
    },
    {
      data: null,
      orderable: false,
      render: (_data: unknown, type: string, user: AdminUser) =>
        type === 'display' ? actionsCell(user, config) : '',
    },
  ]
}

export function initUsersList(): void {
  const tableElement = find('#users-list')
  const config = window.users_list_config
  const modalElement = find('#user-action')
  const form = find<HTMLFormElement>('#user-action form')
  const applyButton = find<HTMLButtonElement>('#user-action-apply')
  const selectAll = find<HTMLInputElement>('#users-select-all')
  if (
    tableElement === null ||
    config === undefined ||
    modalElement === null ||
    form === null ||
    applyButton === null ||
    selectAll === null
  ) {
    return
  }

  const columnTitles = findAll('thead th', tableElement).map(
    ({ textContent }) => textContent.trim()
  )
  const usersApi = new UsersApi(adminApiClient())
  const table: Api<AdminUser> = new DataTable<AdminUser>(tableElement, {
    language: config.language,
    columns: columns(config),
    pageLength: 25,
    lengthMenu: PAGE_LENGTHS,
    order: [[1, 'asc']],
    autoWidth: false,
    ajax: (_data: unknown, callback: (response: object) => void) => {
      usersApi
        .list()
        .then((users) => callback({ data: users }))
        .catch((error: Error) => {
          callback({ data: [] })
          showMessages('danger', [error.message])
        })
    },
    createdRow: (row, user, _index, cells) => {
      find('input[type="checkbox"]', row as HTMLElement)?.setAttribute(
        'aria-label',
        sprintf(message('select_user'), (user as AdminUser).username)
      )
      // shown on a narrow screen, where the table has no header
      LABELLED_COLUMNS.forEach((column) => {
        cells[column]!.dataset.label = columnTitles[column]
      })
    },
    select: {
      style: 'multi',
      selector: 'td:first-child',
      headerCheckbox: false,
      info: false,
    },
    layout: {
      topStart: null,
      topEnd: null,
      bottomStart: 'pageLength',
      bottomEnd: 'paging',
    },
  })

  tableElement.closest('.dt-container')?.classList.add('data-list-container')

  const selectedUsers = () => table.rows({ selected: true }).data().toArray()

  const showSelection = () => {
    const selected = table.rows({ selected: true }).count()
    const listed = table.rows({ search: 'applied' }).count()
    setVisible('#users-selection', selected > 0)
    find('#users-selection-count')!.textContent = selectionLabel(selected)
    selectAll.checked = selected > 0 && selected === listed
    selectAll.indeterminate = selected > 0 && selected < listed
  }

  const showCount = () => {
    const { recordsDisplay } = table.page.info()
    find('#users-count')!.textContent = countLabel(recordsDisplay)
    setVisible(
      find<HTMLElement>('.dt-paging')?.closest<HTMLElement>('.row') ?? null,
      recordsDisplay > Math.min(...PAGE_LENGTHS)
    )
  }

  table.on('select deselect', showSelection)
  table.on('draw', () => {
    showCount()
    showSelection()
  })

  const filterValue = (name: string) =>
    find<HTMLInputElement | HTMLSelectElement>(
      `#users-filters [name="${name}"]`
    )?.value ?? ''
  table.search.fixed('filters', (_text, user) =>
    matchesFilters(user as AdminUser, {
      text: filterValue('text'),
      status: filterValue('status'),
      groupId: Number(filterValue('group')) || null,
    })
  )
  find('#users-filters')?.addEventListener('input', () => {
    table.draw()
    // an action must not change a user that the filters hide
    table.rows({ selected: true, search: 'removed' }).deselect()
  })

  selectAll.addEventListener('change', () => {
    if (selectAll.checked) {
      table.rows({ search: 'applied' }).select()
    } else {
      table.rows().deselect()
    }
  })
  onClick('#users-clear-selection', () => table.rows().deselect())

  const rangeValues: Record<string, () => number> = {
    nb_image_page: initSteppedRange(
      find<HTMLInputElement>('#nb_image_page')!,
      PHOTOS_PER_PAGE,
      find('label[for="nb_image_page"]'),
      message('photos_per_page')
    ),
    recent_period: initSteppedRange(
      find<HTMLInputElement>('#recent_period')!,
      RECENT_PERIODS,
      find('label[for="recent_period"]'),
      message('days')
    ),
  }
  const chosenValue = (action: string): string => {
    const field = find(`[data-action-field="${action}"]`)!

    return (
      rangeValues[action]?.().toString() ??
      find<HTMLSelectElement>('select', field)?.value ??
      find<HTMLInputElement>('input:checked', field)?.value ??
      ''
    )
  }

  const modal = new Modal(modalElement)
  let currentAction = ''
  let targets: AdminUser[] = []

  const askConfirmation = (
    action: string,
    title: string,
    users: AdminUser[]
  ) => {
    currentAction = action
    targets = users
    const isDeletion = action === 'delete'
    find('#user-action-title')!.textContent = title
    find('#user-action-targets')!.textContent =
      users.length <= MAX_NAMES_SHOWN
        ? users.map(({ username }) => username).join(', ')
        : selectionLabel(users.length)
    setVisible('[data-action-field]', false)
    setVisible(`[data-action-field="${action}"]`, true)
    applyButton.textContent = message(isDeletion ? 'delete' : 'apply')
    applyButton.classList.toggle('btn-delete', isDeletion)
    applyButton.classList.toggle('btn-submit', !isDeletion)
    modal.show()
  }

  onClick('[data-bulk-action]', (button) =>
    askConfirmation(
      button.dataset.bulkAction!,
      button.textContent.trim(),
      selectedUsers()
    )
  )
  tableElement.addEventListener('click', (event) => {
    const button = (event.target as HTMLElement).closest<HTMLElement>(
      '[data-row-action]'
    )
    const row = button?.closest('tr')
    if (button && row) {
      askConfirmation(button.dataset.rowAction!, button.textContent.trim(), [
        table.row(row).data(),
      ])
    }
  })

  form.addEventListener('submit', async (event) => {
    event.preventDefault()
    const bulkAction = bulkActionFromField(
      currentAction,
      chosenValue(currentAction)
    )
    if (bulkAction === null) {
      return
    }

    showMessages('info', [])
    applyButton.disabled = true
    const { failed } = await usersApi.apply(targets, bulkAction)
    await new Promise((resolve) => table.ajax.reload(resolve, false))
    applyButton.disabled = false
    modal.hide()

    if (failed.length > 0) {
      showMessages('danger', failureMessages(failed))
    } else {
      showMessages('info', [
        message(
          bulkAction.type === 'delete' ? 'users_deleted' : 'users_updated'
        ),
      ])
    }
  })
}
