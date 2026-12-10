jQuery(document).ready(function($) {

    const bulkForm = $('#bulk-status-form');
    const selectAll = $('#select-all-submissions');

    function updateSelectAll() {
        const boxes = bulkForm.find('.submission-select');
        const selected = boxes.filter(':checked').length;
        selectAll.prop('checked', boxes.length > 0 && selected === boxes.length);
        selectAll.prop('indeterminate', selected > 0 && selected < boxes.length);
    }

    function removeFilteredRow(row, status) {
        const filter = bulkForm.attr('data-status-filter');
        if (filter && filter !== status) {
            row.remove();
            if (!bulkForm.find('tr[data-id]').length) {
                bulkForm.find('tbody').append('<tr class="no-submissions"><td colspan="9">No submissions found.</td></tr>');
            }
        }
        updateSelectAll();
    }

    selectAll.on('change', function() {
        bulkForm.find('.submission-select').prop('checked', this.checked);
        updateSelectAll();
    });
    bulkForm.on('change', '.submission-select', updateSelectAll);
    bulkForm.on('submit', function(event) {
        event.preventDefault();
        const ids = bulkForm.find('.submission-select:checked').map(function() { return this.value; }).get();
        const status = $('#bulk-submission-status').val();
        const message = $('#bulk-status-message').empty().removeClass('notice notice-error notice-warning notice-success');
        if (!ids.length || !status) {
            message.addClass('notice notice-error').append($('<p>').text('Select submissions and a status.'));
            return;
        }
        if (bulkForm.find('.approval-toggle:disabled').length) {
            message.addClass('notice notice-error').append($('<p>').text('Wait for the approval update to finish.'));
            return;
        }
        bulkForm.find('input, select, button').prop('disabled', true);
        $.ajax({
            url: showSubmissionsAdmin.ajaxurl,
            type: 'POST',
            data: { action: 'bulk_update_submission_status', nonce: showSubmissionsAdmin.nonce, ids: ids, status: status },
            success: function(response) {
                if (!response.success) {
                    message.addClass('notice notice-error').append($('<p>').text(response.data || 'Failed to update submissions.'));
                    return;
                }
                const result = response.data;
                result.updated.forEach(item => {
                    const row = bulkForm.find('tr[data-id]').filter(function() { return String($(this).data('id')) === String(item.id); });
                    row.find('.submission-status').text(result.status);
                    row.find('.approval-toggle').prop('checked', result.status === 'Approved');
                    row.find('.submission-select').prop('checked', false);
                    removeFilteredRow(row, result.status);
                });
                const hasWarnings = result.updated.some(item => item.warning);
                message.addClass('notice ' + (result.failed.length ? 'notice-error' : hasWarnings ? 'notice-warning' : 'notice-success'));
                message.append($('<p>').text(`Updated ${result.updated.length} submission(s).`));
                result.failed.forEach(item => message.append($('<p>').text(`Submission #${item.id}: ${item.message}`)));
                result.updated.filter(item => item.warning).forEach(item => message.append($('<p>').text(`Submission #${item.id}: ${item.warning}`)));
                updateSelectAll();
            },
            error: function() {
                message.addClass('notice notice-error').append($('<p>').text('The bulk update did not return a response. Reload the list to check which submissions were updated.'));
            },
            complete: function() {
                bulkForm.find('input, select, button').prop('disabled', false);
            }
        });
    });

    // Approval toggle handler
    $('tr[data-id] .approval-toggle').on('change', function() {
        const toggle = $(this);
        const row = $(this).closest('tr');
        const submissionId = row.data('id');
        const approved = $(this).prop('checked');

        toggle.prop('disabled', true);
        $.ajax({
            url: showSubmissionsAdmin.ajaxurl,
            type: 'POST',
            data: {
                action: 'update_submission_approval',
                nonce: showSubmissionsAdmin.nonce,
                id: submissionId,
                approved: approved
            },
            success: function(response) {
                if (response.success) {
                    row.find('.submission-status').text(response.data.status);
                    if (response.data.warning) alert(response.data.warning);
                    removeFilteredRow(row, response.data.status);
                } else {
                    toggle.prop('checked', !approved);
                    alert(response.data || 'Error updating status.');
                }
            },
            error: function() {
                toggle.prop('checked', !approved);
                alert('Error updating status.');
            },
            complete: function() {
                toggle.prop('disabled', false);
            }
        });
    });

    $('#submission-details-form #approved').on('change', function() {
        $('#status').val(this.checked ? 'Approved' : 'Edited');
    });
    $('#submission-details-form #status').on('change', function() {
        $('#approved').prop('checked', this.value === 'Approved');
    });

    // View Details button handler
    $('.view-details').on('click', function() {
        const id = $(this).closest('tr').data('id');
        window.location.href = `admin.php?page=show-submission-details&id=${id}`;
    });

    // Handle submission deletion
    $('.delete-submission').on('click', function (e) {
      e.preventDefault();

      if (!confirm('Are you sure you want to delete this submission?')) {
        return;
      }

      const self = $(this);
      const submissionId = self.closest('tr').data('id');

      $.ajax({
        url: showSubmissionsAdmin.ajaxurl,
        type: 'POST',
        data: {
          action: 'delete_submission',
          nonce: showSubmissionsAdmin.nonce,
          id: submissionId,
        },
        success: function (response) {
          if (response.success) {
            self.closest('tr').fadeOut(300, function () {
              $(this).remove();
              updateSelectAll();
            });
          } else {
            alert(response.data || 'Failed to delete submission.');
          }
        },
        error: function () {
          alert('An error occurred while trying to delete the submission.');
        },
      });
    });


    // Add to Media Library button handler
    $('.add-to-media-library').on('click', function() {
        const button = $(this);
        const filename = button.data('filename');
        const submissionId = new URLSearchParams(window.location.search).get('id');
        const imageContainer = button.closest('.submission-image');

        button.prop('disabled', true).text('Processing...');

        $.ajax({
            url: showSubmissionsAdmin.ajaxurl,
            type: 'POST',
            data: {
                action: 'add_to_media_library',
                nonce: showSubmissionsAdmin.nonce,
                filename: filename,
                submission_id: submissionId
            },
            success: function(response) {
                if (response.success) {
                    // Create "View in Media Library" link
                    const viewLink = $('<a>', {
                        href: `upload.php?item=${response.data.attachment_id}`,
                        text: 'View in Media Library',
                        class: 'button',
                        target: '_blank'
                    });

                    // Replace the "Add to Media Library" button with the view link
                    button.replaceWith(viewLink);

                    // Show success message
                    const message = $('<div>', {
                        class: 'notice notice-success is-dismissible',
                        style: 'margin-top: 10px;'
                    }).text(response.data.message);

                    imageContainer.append(message);

                    // Fade out success message after 5 seconds
                    setTimeout(() => {
                        message.fadeOut(() => message.remove());
                    }, 5000);
                } else {
                    alert('Error: ' + response.data);
                    button.prop('disabled', false).text('Add to Media Library');
                }
            },
            error: function() {
                alert('Error processing request');
                button.prop('disabled', false).text('Add to Media Library');
            }
        });
    });
});