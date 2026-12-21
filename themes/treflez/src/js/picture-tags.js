import 'selectize';
import { searchTags, setImageTags } from './api/image';

$.flashMessage = function(source, data) {
    $(source).html('');
    $(source)
        .hide()
        .append(data)
        .fadeIn(500); //.fadeOut(3000);
};

$.fn.flashMessage = function(data) {
    this.each(function() {
        new $.flashMessage(this, data);
    });
};

function changeSubmitStatus(status) {
    if (status == 'disabled') {
        $('#user-tags-update')
            .prop('disabled', true)
            .addClass('disabled')
            .css('cursor', 'default');
    } else {
        $('#user-tags-update')
            .prop('disabled', false)
            .removeClass('disabled')
            .css('cursor', 'pointer');
    }
}

function formResponse(errorMessage) {
    let message = '';
    changeSubmitStatus('disabled');

    message += '<div class="alert-dissmissible';

    if (errorMessage === null) {
        message += ' alert alert-info">' + user_tags.tags_updated;
    } else {
        message += ' alert alert-error">' + $('<span>').text(errorMessage).html();
    }
    message += '<button type="button" class="close" data-dismiss="alert" aria-label="Close">';
    message += '<span aria-hidden="true">&times;</span>';
    message += '</button>';
    message += '</div>';

    if (message !== '') {
        $('.flash-messages').flashMessage(message);
    }
}

$(function() {
    if ($('#user-tags').length == 0) {
        return;
    }

    $.user_tags_target = $('#user-tags');
    $.user_tags_target.after('<div class="flash-messages"></div>');
    changeSubmitStatus('disabled');

    $('.edit-tags').click(function() {
        $.user_tags_target.parent().toggleClass('js-hidden');
    });

    var selectize_options = {
        delimiter: ',',
        persist: false,
        valueField: 'id',
        labelField: 'name',
        searchField: 'name',
        load: function(query, callback) {
            if (!query.length) {
                return callback;
            }
            searchTags(phyxo_root_url, query)
                .then(function(tags) {
                    callback(tags.map(function(tag) {
                        return { id: '~~' + tag.id + '~~', name: tag.name };
                    }));
                })
                .catch(function() {
                    callback();
                });
        },
        onChange: function() {
            changeSubmitStatus('enabled');
        }
    };

    if (user_tags.allow_delete) {
        selectize_options.plugins = ['remove_button'];
    }
    if (user_tags.allow_creation) {
        selectize_options.create = true;
    }
    $.user_tags_target.selectize(selectize_options);
});

$('#user-tags-form').submit(function(e) {
    e.preventDefault();

    const imageId = $(this).find('input[name="image_id"]').val();
    setImageTags(phyxo_root_url, imageId, $.user_tags_target.val() || [])
        .then(function() {
            formResponse(null);
        })
        .catch(function(error) {
            formResponse(error.message);
        });
});
