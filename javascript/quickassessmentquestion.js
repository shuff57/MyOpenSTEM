$(function() {
    var form = document.getElementById('quick-question-form');
    if (!form) { return; }
    var type = document.getElementById('quick-question-type');
    var status = document.getElementById('quick-question-status');
    var submit = form.querySelector('button[type=submit]');

    function updateFields() {
        $(form).find('[data-quick-types]').each(function() {
            var active = this.dataset.quickTypes.split(' ').includes(type.value);
            this.hidden = !active;
            $(this).find(':input').prop('disabled', !active);
        });
    }

    type.addEventListener('change', updateFields);
    updateFields();
    $(form).on('submit', function(event) {
        event.preventDefault();
        if (anyEditorIsDirty()) {
            status.textContent = _('Save the assessment text edits before adding a question.');
            return;
        }
        var fields = $(form).serializeArray();
        fields.push({name: 'lastitemhash', value: lastitemhash});
        submit.disabled = true;
        status.textContent = _('Adding question');
        $.ajax({type: 'POST', url: form.action, data: fields, dataType: 'json'}).done(function(result) {
            if (result.error) {
                status.textContent = result.error;
                return;
            }
            doneadding(result);
            var previousType = type.value;
            form.reset();
            type.value = previousType;
            updateFields();
            status.textContent = _('Question added to the assessment.');
        }).fail(function() {
            status.textContent = _('Could not add the question.');
        }).always(function() {
            submit.disabled = false;
        });
    });
});
