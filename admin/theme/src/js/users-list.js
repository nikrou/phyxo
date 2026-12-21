import Slider from 'bootstrap-slider'
import 'selectize'
import _ from 'underscore'

import DataTable from 'datatables.net'
import 'datatables.net-bs5'
import 'datatables.net-select'
import 'datatables.net-buttons'
import 'sprintf-js'

import { adminApiClient } from './api-client'
import { failureMessages, UsersApi } from './users-api'

$(function () {
  const usersApi = new UsersApi(adminApiClient())
  const users_list = $('#users-list')
  let datatable

  if (users_list.length > 0) {
    datatable = users_list.DataTable({
      lengthMenu: [5, 10, 25],
      pageLength: users_list_config.pageLength,
      ajax: function (data, callback) {
        usersApi
          .list()
          .then((users) => callback({ data: users }))
          .catch((error) => {
            callback({ data: [] })
            showMessages('danger', [error.message])
          })
      },
      columns: users_list_config.columns,
      language: users_list_config.language,
      select: {
        style: 'multi',
        selector: 'td:first-child input[type="checkbox"]',
      },
      dom: 'lifrtpB',
      buttons: [
        {
          text: users_list_config.language.select.select_all,
          className: 'btn btn-primary',
          action: function () {
            datatable.rows().select()
          },
        },
        {
          text: users_list_config.language.select.select_none,
          className: 'btn btn-secondary',
          action: function () {
            datatable.rows().deselect()
          },
        },
        {
          text: users_list_config.language.select.invert_selection,
          className: 'btn btn-success',
          action: function () {
            const rows_selected = datatable.rows({ selected: true })
            datatable.rows().select()
            rows_selected.deselect()
          },
        },
      ],
      columnDefs: [
        {
          targets: 0,
          searchable: false,
          orderable: false,
          className: 'select-checkbox',
          render: function (data, type, user, meta) {
            return '<input type="checkbox" data-user_id="' + data + '">'
          },
        },
        {
          targets: 1,
          render: function (data, type, user, meta) {
            return `<a href="${adminUserEdit.replace(dummyUser, user.id)}" class="details-control"><i class="fa fa-edit"></i>${_.escape(data)}</a>`
          },
        },
        {
          targets: 2,
          render: function (data, type, user, meta) {
            return _.escape(statusLabels[data] ?? data)
          },
        },
        {
          targets: 3,
          render: function (data, type, user, meta) {
            return _.escape(data ?? '')
          },
        },
        {
          targets: 4,
          render: function (data, type, user, meta) {
            return _.escape(
              (data ?? [])
                .map((groupId) => groups[groupId] ?? groupId)
                .join(', ')
            )
          },
        },
        {
          targets: 5,
          render: function (data, type, user, meta) {
            return levels[data] ?? ''
          },
        },
        {
          targets: 6,
          render: function (data, type, user, meta) {
            if (!data || type !== 'display') {
              return data ?? ''
            }

            return formatDate(data)
          },
        },
      ],
    })

    datatable.on('select', function (e, dt, type, indexes) {
      datatable.rows(indexes).every(function (id, tableCounter, rowCounter) {
        $(this.node()).find('[type="checkbox"]').prop('checked', true)
      })

      if (datatable.rows({ selected: true }).count() > 0) {
        $('#forbidAction').hide()
        $('#permitAction').show()
      }
    })

    datatable.on('deselect', function (e, dt, type, indexes) {
      datatable.rows(indexes).every(function (id, tableCounter, rowCounter) {
        $(this.node()).find('[type="checkbox"]').prop('checked', false)
      })

      if (datatable.rows({ selected: true }).count() === 0) {
        $('#forbidAction').show()
        $('#permitAction').hide()
      }
    })

    datatable.on('click', '.details-control', function () {
      const tr = $(this).parents('tr')
      const row = datatable.row(tr)

      if (row.child.isShown()) {
        row.child.hide()
        tr.removeClass('shown')
      } else {
        _.templateSettings.variable = 'user'
        const template = _.template($('script.userDetails').html())

        let formUser = prepareFormUser(row.data())
        row.child(template(formUser)).show()
        tr.addClass('shown')

        $('[data-selectize=groups]').selectize({
          valueField: 'value',
          labelField: 'label',
          searchField: ['label'],
          plugins: ['remove_button'],
        })

        const groupSelectize = $('[data-selectize=groups]')[0].selectize

        groupSelectize.load(function (callback) {
          callback(formUser.groupOptions)
        })

        $.each(
          $.grep(formUser.groupOptions, function (group) {
            return group.isSelected
          }),
          function (i, group) {
            groupSelectize.addItem(group.value)
          }
        )

        /* nb_image_page slider */
        const nb_image_page_init = nb_image_page_values.indexOf(
          Number(
            $('#user' + formUser.id + ' input[name="nb_image_page"]').val()
          )
        )
        $('#user' + formUser.id + ' .nb_image_page_infos').html(
          getNbImagePageInfoFromIdx(nb_image_page_init)
        )

        const slider_images = new Slider(
          '#user' + formUser.id + ' [name="nb_image_page"]',
          {
            min: 0,
            max: nb_image_page_values.length - 1,
            value: nb_image_page_init,
          }
        )
        slider_images.on('change', function (values) {
          $('#user' + formUser.id + ' .nb_image_page_infos').html(
            getNbImagePageInfoFromIdx(values.newValue)
          )
        })

        /* recent_period slider */
        const recent_period_init = Math.max(
          0,
          recent_period_values.indexOf(
            Number(
              $('#user' + formUser.id + ' input[name="recent_period"]').val()
            )
          )
        )
        $('#user' + formUser.id + ' .recent_period_infos').html(
          getRecentPeriodInfoFromIdx(recent_period_init)
        )

        const slider_period = new Slider(
          '#user' + formUser.id + ' [name="recent_period"]',
          {
            min: 0,
            max: recent_period_values.length - 1,
            value: recent_period_init,
          }
        )
        slider_period.on('change', function (values) {
          $('#user' + formUser.id + ' .recent_period_infos').html(
            getRecentPeriodInfoFromIdx(values.newValue)
          )
        })

        $('#user' + formUser.id + ' input[type=submit]').prop('disabled', true)
      }
    })

    function prepareFormUser(user) {
      /* Prepare data for template */
      user.statusOptions = []
      $('#action select[name="status"] option').each(function () {
        let option = {
          value: $(this).val(),
          label: $(this).html(),
          isSelected: false,
        }

        if (user.status == $(this).val()) {
          option.isSelected = true
        }

        user.statusOptions.push(option)
      })

      user.levelOptions = []
      $('#action select[name="level"] option').each(function () {
        let option = {
          value: $(this).val(),
          label: $(this).html(),
          isSelected: false,
        }

        if (user.level == $(this).val()) {
          option.isSelected = true
        }

        user.levelOptions.push(option)
      })

      user.groupOptions = []
      $('#action select[name=associate] option').each(function () {
        let option = {
          value: $(this).val(),
          label: $(this).html(),
          isSelected: false,
        }

        if (user.groupIds.includes(parseInt($(this).val(), 10))) {
          option.isSelected = true
        }

        user.groupOptions.push(option)
      })

      user.themeOptions = []
      $('#action select[name=theme] option').each(function () {
        let option = {
          value: $(this).val(),
          label: $(this).html(),
          isSelected: false,
        }

        if (user.theme == $(this).val()) {
          option.isSelected = true
        }

        user.themeOptions.push(option)
      })

      user.languageOptions = []
      $('#action select[name=language] option').each(function () {
        let option = {
          value: $(this).val(),
          label: $(this).html(),
          isSelected: false,
        }

        if (user.language == $(this).val()) {
          option.isSelected = true
        }

        user.languageOptions.push(option)
      })

      user.isGuest = user.id == guestUser
      user.isProtected = protectedUsers.indexOf(user.id) != -1

      user.registeredOn_string = user.registrationDate
        ? sprintf(
            phyxo_msg.registeredOn_pattern,
            formatDate(user.registrationDate)
          )
        : ''

      user.lastVisit_string = ''
      if (user.lastVisit) {
        user.lastVisit_string = sprintf(
          phyxo_msg.lastVisit_pattern,
          formatDate(user.lastVisit, true),
          formatSince(user.lastVisit)
        )
      }

      // names used by the template
      user.mail_address = user.email || ''
      user.enabled_high = user.enabledHigh
      user.nb_image_page = user.nbImagePage
      user.recent_period = user.recentPeriod
      user.show_nb_comments = user.showNbComments
      user.show_nb_hits = user.showNbHits

      $('#action select[name=status] option').each(function () {
        if (user.status == $(this).val()) {
          user.statusLabel = $(this).html()
        }
      })

      return user
    }

    function formatDate(date, withTime = false) {
      const options = { dateStyle: 'long' }
      if (withTime) {
        options.timeStyle = 'short'
      }

      return new Intl.DateTimeFormat(
        document.documentElement.lang || undefined,
        options
      ).format(new Date(date))
    }

    function formatSince(date) {
      const days = Math.round((new Date(date) - new Date()) / 86400000)

      return new Intl.RelativeTimeFormat(
        document.documentElement.lang || undefined,
        { numeric: 'auto' }
      ).format(days, 'day')
    }

    function showMessages(type, messages) {
      const $alert = $('.users-messages')
      $alert.empty().removeClass('alert-info alert-danger')
      messages.forEach((message) => {
        $alert.append(
          $('<p>').text((type === 'info' ? '\u2714 ' : '') + message)
        )
      })
      $alert.addClass('alert-' + type).show()
    }

    function hideMessages() {
      $('.users-messages').empty().removeClass('alert-info alert-danger').hide()
    }

    function patchUser(userId, body) {
      return usersApi.update(parseInt(userId, 10), body)
    }

    const recent_period_values = [
      0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20,
      25, 30, 40, 50, 60, 80, 99,
    ]

    function getRecentPeriodInfoFromIdx(idx) {
      return phyxo_msg.days.replace('%d', recent_period_values[idx])
    }

    const nb_image_page_values = [
      1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21,
      22, 23, 24, 25, 26, 27, 28, 29, 30, 35, 40, 45, 50, 60, 70, 80, 90, 100,
      200, 300, 500, 999,
    ]

    function getNbImagePageInfoFromIdx(idx) {
      return phyxo_msg.photos_per_page.replace('%d', nb_image_page_values[idx])
    }

    $(document).on('click', '#changePassword [type="submit"]', function () {
      const userId = $(this)
        .parentsUntil('form')
        .parent()
        .find('input[name=user_id]')
        .val()
      const password = $('#changePassword input[type="text"]').val()

      $('#changePassword input[type="text"]').val('')
      $('#changePassword').toggle('slow')
      hideMessages()

      patchUser(userId, { password })
        .then(() => {
          showMessages('info', [phyxo_msg.user_password_updated])
          datatable.ajax.reload()
        })
        .catch((error) => showMessages('danger', [error.message]))

      return false
    })

    $(document).on('click', '#changeUsername [type="submit"]', function () {
      const userId = $(this)
        .parentsUntil('form')
        .parent()
        .find('input[name=user_id]')
        .val()
      const username = $('#changeUsername input[type=text]').val()

      $('#changeUsername input[type="text"]').val('')
      $('#changeUsername').toggle('slow')
      hideMessages()

      patchUser(userId, { username })
        .then((user) => {
          showMessages('info', [
            sprintf(phyxo_msg.username_changed_pattern, user.username),
          ])
          datatable.ajax.reload()
        })
        .catch((error) => showMessages('danger', [error.message]))

      return false
    })

    $(document).on(
      'change',
      '.user-infos input, .user-infos select',
      function () {
        const userId = $(this)
          .parentsUntil('form')
          .parent()
          .find('input[name=user_id]')
          .val()

        $('#user' + userId + ' input[type=submit]').prop('disabled', false)
      }
    )

    /* delete user */
    $(document).on('click', '#user-delete', function () {
      if (!confirm(phyxo_msg.are_you_sure)) {
        return false
      }

      const userId = $(this).data('user_id')
      const username = $(this).data('username')

      $('#confirm_deletion').prop('checked', false)
      hideMessages()

      usersApi
        .delete(parseInt(userId, 10))
        .then(() => {
          datatable.ajax.reload()
          showMessages('info', [sprintf(phyxo_msg.user_deleted, username)])
        })
        .catch((error) => showMessages('danger', [error.message]))

      return false
    })

    $(document).on('click', '.user-infos input[type=submit]', function () {
      const userId = $(this).data('user_id')
      const $form = $('#user' + userId)
      const body = {}

      const email = $form.find('input[name="email"]').val()
      if (email) {
        body.email = email
      }

      const status = $form.find('[name="status"]').val()
      if (status) {
        body.status = status
      }

      const level = $form.find('[name="level"]').val()
      if (level !== undefined && level !== '') {
        body.level = parseInt(level, 10)
      }

      body.enabledHigh = $form.find('input[name="enabled_high"]').is(':checked')
      body.groupIds = ($form.find('select[name="group_id[]"]').val() || []).map(
        (group) => parseInt(group, 10)
      )
      body.nbImagePage =
        nb_image_page_values[$form.find('input[name="nb_image_page"]').val()]

      const theme = $form.find('[name="theme"]').val()
      if (theme) {
        body.theme = theme
      }

      const language = $form.find('[name="language"]').val()
      if (language) {
        body.language = language
      }

      body.recentPeriod =
        recent_period_values[$form.find('input[name="recent_period"]').val()]
      body.expand = $form.find('input[name="expand"]').is(':checked')
      body.showNbComments = $form
        .find('input[name="show_nb_comments"]')
        .is(':checked')
      body.showNbHits = $form.find('input[name="show_nb_hits"]').is(':checked')

      hideMessages()
      patchUser(userId, body)
        .then(() => {
          datatable.ajax.reload()
          showMessages('info', [phyxo_msg.user_infos_updated])
        })
        .catch((error) => showMessages('danger', [error.message]))

      return false
    })

    /**
     * Action management
     */
    $('[id^=action_]').hide()
    $('#permitAction input[type=submit]').prop('disabled', true)
    let actionSlidersCreated = false
    $('select[name="selectAction"]').change(function () {
      $('#permitAction input[type=submit]').prop('disabled', false)
      $('[id^=action_]').hide()
      $('#action_' + $(this).prop('value')).show()

      if (actionSlidersCreated) {
        if ($(this).val() != -1) {
          $('#applyActionBlock').show()
        } else {
          $('#applyActionBlock').hide()
        }

        return
      }
      actionSlidersCreated = true

      /* nb_image_page slider: the field holds a number of photos, the slider an index */
      const nb_image_page_init = Math.max(
        0,
        nb_image_page_values.indexOf(
          Number($('#action_nb_image_page input[name="nb_image_page"]').val())
        )
      )
      $('#action_nb_image_page .nb_image_page_infos').html(
        getNbImagePageInfoFromIdx(nb_image_page_init)
      )

      const slider_images = new Slider(
        '#action_nb_image_page [name="nb_image_page"]',
        {
          min: 0,
          max: nb_image_page_values.length - 1,
          value: nb_image_page_init,
        }
      )
      slider_images.on('change', function (values) {
        $('#action_nb_image_page .nb_image_page_infos').html(
          getNbImagePageInfoFromIdx(values.newValue)
        )
      })

      /* recent_period slider */
      const recent_period_init = Math.max(
        0,
        recent_period_values.indexOf(
          Number($('#action_recent_period input[name="recent_period"]').val())
        )
      )
      $('#action_recent_period .recent_period_infos').html(
        getRecentPeriodInfoFromIdx(recent_period_init)
      )

      const slider_period = new Slider(
        '#action_recent_period [name="recent_period"]',
        {
          min: 0,
          max: recent_period_values.length - 1,
          value: recent_period_init,
        }
      )
      slider_period.on('change', function (values) {
        $('#action_recent_period .recent_period_infos').html(
          getRecentPeriodInfoFromIdx(values.newValue)
        )
      })

      if ($(this).val() != -1) {
        $('#applyActionBlock').show()
      } else {
        $('#applyActionBlock').hide()
      }
    })

    $('#applyAction').click(function () {
      const action = $('select[name="selectAction"]').prop('value')
      const users = datatable.rows({ selected: true }).data().toArray()
      const radio = (name) =>
        $(`input[name="${name}"]:checked`).val() === 'true'
      let bulkAction
      const change = (values) => ({ type: 'change', change: values })

      switch (action) {
        case 'delete':
          if (!$('input[name="confirm_deletion"]').is(':checked')) {
            alert(phyxo_msg.missing_confirm)
            return false
          }
          bulkAction = { type: 'delete' }
          break
        case 'group_associate':
          bulkAction = {
            type: 'group_associate',
            groupId: parseInt($('select[name="associate"]').prop('value'), 10),
          }
          break
        case 'group_dissociate':
          bulkAction = {
            type: 'group_dissociate',
            groupId: parseInt($('select[name="dissociate"]').prop('value'), 10),
          }
          break
        case 'status':
          bulkAction = change({
            status: $('select[name="status"]').prop('value'),
          })
          break
        case 'enabled_high':
          bulkAction = change({ enabledHigh: radio('enabled_high') })
          break
        case 'level':
          bulkAction = change({
            level: parseInt($('select[name="level"]').val(), 10),
          })
          break
        case 'nb_image_page':
          bulkAction = change({
            nbImagePage:
              nb_image_page_values[
                $('#action_nb_image_page input[name="nb_image_page"]').val()
              ],
          })
          break
        case 'theme':
          bulkAction = change({ theme: $('select[name="theme"]').val() })
          break
        case 'language':
          bulkAction = change({ language: $('select[name="language"]').val() })
          break
        case 'recent_period':
          bulkAction = change({
            recentPeriod:
              recent_period_values[
                $('#action_recent_period input[name="recent_period"]').val()
              ],
          })
          break
        case 'expand':
          bulkAction = change({ expand: radio('expand') })
          break
        case 'show_nb_comments':
          bulkAction = change({ showNbComments: radio('show_nb_comments') })
          break
        case 'show_nb_hits':
          bulkAction = change({ showNbHits: radio('show_nb_hits') })
          break
        default:
          alert('Unexpected action')
          return false
      }

      const alert_message =
        action === 'delete' ? phyxo_msg.users_deleted : phyxo_msg.users_updated

      $('#confirm_deletion').prop('checked', false)
      hideMessages()

      usersApi.apply(users, bulkAction).then(({ succeeded, failed }) => {
        datatable.ajax.reload()
        $('[name="selectAction"]').val(-1)
        $('[id^=action_]').hide()
        $('#permitAction input[type=submit]').prop('disabled', true)
        $('#forbidAction').show()
        $('#permitAction').hide()

        if (failed.length > 0) {
          showMessages('danger', failureMessages(failed))
        } else if (succeeded.length > 0) {
          showMessages('info', [alert_message])
        }
      })

      return false
    })
  }
})
