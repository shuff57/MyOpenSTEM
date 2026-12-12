$(function() {
    var form = document.getElementById('quick-question-form');
    if (!form) { return; }
    var type = document.getElementById('quick-question-type');
    var status = document.getElementById('quick-question-status');
    var submit = form.querySelector('button[type=submit]');
    var figureFile = document.getElementById('quick-figure-file');
    var figurePreview = document.getElementById('quick-figure-preview');
    var figureRemove = document.getElementById('quick-figure-remove');
    var figureURL;

    function updateFields() {
        $(form).find('[data-quick-types]').each(function() {
            var active = this.dataset.quickTypes.split(' ').includes(type.value);
            this.hidden = !active;
            $(this).find(':input').prop('disabled', !active);
        });
    }

    function updateFigurePreview() {
        if (figureURL) {
            URL.revokeObjectURL(figureURL);
        }
        var file = figureFile.files[0];
        figureRemove.hidden = !file;
        figureURL = file && (!file.type || file.type === 'image/png') ? URL.createObjectURL(file) : null;
        figurePreview.hidden = !figureURL;
        if (figureURL) {
            figurePreview.src = figureURL;
        } else {
            figurePreview.removeAttribute('src');
        }
    }

    type.addEventListener('change', updateFields);
    figureFile.addEventListener('change', updateFigurePreview);
    figureRemove.addEventListener('click', function() {
        figureFile.value = '';
        document.getElementById('quick-figure-alt').value = '';
        updateFigurePreview();
        figureFile.focus();
    });
    updateFields();
    $(form).on('submit', function(event) {
        event.preventDefault();
        if (anyEditorIsDirty()) {
            status.textContent = _('Save the assessment text edits before adding a question.');
            return;
        }
        var fields = new FormData(form);
        fields.append('lastitemhash', lastitemhash);
        submit.disabled = true;
        status.textContent = _('Adding question');
        $.ajax({type: 'POST', url: form.action, data: fields, dataType: 'json', contentType: false, processData: false}).done(function(result) {
            if (result.error) {
                status.textContent = result.error;
                return;
            }
            doneadding(result);
            var previousType = type.value;
            form.reset();
            type.value = previousType;
            updateFields();
            updateFigurePreview();
            status.textContent = _('Question added to the assessment.');
        }).fail(function() {
            status.textContent = _('Could not add the question.');
        }).always(function() {
            submit.disabled = false;
        });
    });
});
