jQuery(document).ready(function($) {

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