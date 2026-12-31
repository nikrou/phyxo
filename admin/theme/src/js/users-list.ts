/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import DataTable, { type Api, type Config } from 'datatables.net-bs5'
import 'datatables.net-buttons-bs5'
import 'datatables.net-select-bs5'

import { adminApiClient } from './api-client'
import { checkedValue, fieldValue, find, isChecked, setVisible } from './dom'
import { message } from './page-config'
import { initSteppedRange } from './range-pair'
import {
  type AdminUser,
  type BulkAction,
  failureMessages,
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

function editLink(user: AdminUser): HTMLAnchorElement {
  const link = document.createElement('a')
  link.href = (window.adminUserEdit ?? '').replace(
    String(window.dummyUser),
    String(user.id)
  )
  const icon = document.createElement('i')
  icon.className = 'fa fa-edit me-1'
  link.append(icon, user.username)

  return link
}

function columnDefinitions(): Config['columnDefs'] {
  const text = DataTable.render.text()

  return [
    {
      targets: 0,
      searchable: false,
      orderable: false,
      render: DataTable.render.select(),
    },
    {
      targets: 1,
      render: (username: string, type: string, user: AdminUser) =>
        type === 'display' ? editLink(user) : username,
    },
    {
      targets: 2,
      render: (status: string) => window.statusLabels?.[status] ?? status,
    },
    { targets: 3, render: text },
    {
      targets: 4,
      render: {
        _: (groupIds: number[] | null) =>
          (groupIds ?? []).map((id) => window.groups?.[id] ?? id).join(', '),
        display: (groupIds: number[] | null) => {
          const names = document.createElement('span')
          names.textContent = (groupIds ?? [])
            .map((id) => window.groups?.[id] ?? id)
            .join(', ')

          return names
        },
      },
    },
    {
      targets: 5,
      render: (level: number) => window.levels?.[level] ?? '',
    },
    {
      targets: 6,
      render: (date: string | null, type: string) =>
        date !== null && type === 'display' ? formatDate(date) : (date ?? ''),
    },
  ]
}

function bulkActionFromForm(
  action: string,
  photosPerPage: () => number,
  recentPeriod: () => number
): BulkAction | null {
  const isYes = (name: string) => checkedValue(name) === 'true'

  switch (action) {
    case 'delete':
      return { type: 'delete' }
    case 'group_associate':
      return {
        type: 'group_associate',
        groupId: parseInt(fieldValue('associate'), 10),
      }
    case 'group_dissociate':
      return {
        type: 'group_dissociate',
        groupId: parseInt(fieldValue('dissociate'), 10),
      }
    case 'status':
      return { type: 'change', change: { status: fieldValue('status') } }
    case 'enabled_high':
      return {
        type: 'change',
        change: { enabledHigh: isYes('enabled_high') },
      }
    case 'level':
      return {
        type: 'change',
        change: { level: parseInt(fieldValue('level'), 10) },
      }
    case 'nb_image_page':
      return { type: 'change', change: { nbImagePage: photosPerPage() } }
    case 'theme':
      return { type: 'change', change: { theme: fieldValue('theme') } }
    case 'language':
      return { type: 'change', change: { language: fieldValue('language') } }
    case 'recent_period':
      return { type: 'change', change: { recentPeriod: recentPeriod() } }
    case 'expand':
      return { type: 'change', change: { expand: isYes('expand') } }
    case 'show_nb_comments':
      return {
        type: 'change',
        change: { showNbComments: isYes('show_nb_comments') },
      }
    case 'show_nb_hits':
      return { type: 'change', change: { showNbHits: isYes('show_nb_hits') } }
    default:
      return null
  }
}

export function initUsersList(): void {
  const tableElement = find('#users-list')
  const config = window.users_list_config
  const actionSelect = find<HTMLSelectElement>('select[name="selectAction"]')
  const applyButton = find<HTMLButtonElement>('#applyAction')
  if (
    tableElement === null ||
    config === undefined ||
    actionSelect === null ||
    applyButton === null
  ) {
    return
  }

  const usersApi = new UsersApi(adminApiClient())
  const table: Api<AdminUser> = new DataTable<AdminUser>(tableElement, {
    ...config,
    lengthMenu: [5, 10, 25],
    order: [[1, 'asc']],
    ajax: (_data: unknown, callback: (response: object) => void) => {
      usersApi
        .list()
        .then((users) => callback({ data: users }))
        .catch((error: Error) => {
          callback({ data: [] })
          showMessages('danger', [error.message])
        })
    },
    columnDefs: columnDefinitions(),
    select: {
      style: 'multi',
      selector: 'td:first-child',
      headerCheckbox: false,
    },
    layout: {
      topStart: 'pageLength',
      topEnd: 'search',
      bottomStart: 'info',
      bottomEnd: 'paging',
      bottom2Start: {
        buttons: [
          {
            text: message('select_all'),
            className: 'btn-all',
            action: () => void table.rows().select(),
          },
          {
            text: message('select_none'),
            className: 'btn-none',
            action: () => void table.rows().deselect(),
          },
          {
            text: message('invert_selection'),
            className: 'btn-invert',
            action: () => {
              const selected = table.rows({ selected: true })
              table.rows({ selected: false }).select()
              selected.deselect()
            },
          },
        ],
      },
    },
  })

  const photosPerPage = initSteppedRange(
    find<HTMLInputElement>('#action_nb_image_page input')!,
    PHOTOS_PER_PAGE,
    find('.nb_image_page_infos'),
    message('photos_per_page')
  )
  const recentPeriod = initSteppedRange(
    find<HTMLInputElement>('#action_recent_period input')!,
    RECENT_PERIODS,
    find('.recent_period_infos'),
    message('days')
  )

  const showSelection = () => {
    const hasSelection = table.rows({ selected: true }).count() > 0
    setVisible('#permitAction', hasSelection)
    setVisible('#forbidAction', !hasSelection)
  }
  const showAction = () => {
    setVisible('[id^="action_"]', false)
    setVisible(find(`#action_${actionSelect.value}`), true)
    setVisible('#applyActionBlock', actionSelect.value !== '-1')
  }
  showSelection()
  showAction()
  table.on('select deselect draw', showSelection)
  actionSelect.addEventListener('change', showAction)

  applyButton.addEventListener('click', async () => {
    const action = actionSelect.value
    const bulkAction = bulkActionFromForm(action, photosPerPage, recentPeriod)
    if (bulkAction === null) {
      return
    }
    if (action === 'delete' && !isChecked('#confirm_deletion')) {
      window.alert(message('missing_confirm'))
      return
    }

    const users = table.rows({ selected: true }).data().toArray()
    showMessages('info', [])
    applyButton.disabled = true
    const { failed } = await usersApi.apply(users, bulkAction)
    await new Promise((resolve) => table.ajax.reload(resolve, false))
    applyButton.disabled = false
    actionSelect.value = '-1'
    showAction()
    find<HTMLInputElement>('#confirm_deletion')!.checked = false

    if (failed.length > 0) {
      showMessages('danger', failureMessages(failed))
    } else {
      showMessages('info', [
        message(action === 'delete' ? 'users_deleted' : 'users_updated'),
      ])
    }
  })
}
