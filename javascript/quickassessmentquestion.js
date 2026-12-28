$(function() {
    var form = document.getElementById('quick-question-form');
    if (!form) { return; }
    var type = document.getElementById('quick-question-type');
    var status = document.getElementById('quick-question-status');
    var submit = form.querySelector('button[type=submit]');
    var figureFile = document.getElementById('quick-figure-file');
    var figurePreview = document.getElementById('quick-figure-preview');
    var figureRemove = document.getElementById('quick-figure-remove');
    var scienceTemplate = document.getElementById('quick-science-template');
    var scienceLoad = document.getElementById('quick-science-load');
    var scienceData = JSON.parse(document.getElementById('quick-science-data').textContent);
    var questionFields = document.getElementById('quick-question-fields');
    var multipartFields = document.getElementById('quick-multipart-fields');
    var parts = document.getElementById('quick-multipart-parts');
    var partTemplate = document.getElementById('quick-multipart-part-template');
    var addPartButton = document.getElementById('quick-multipart-add');
    var customPartPoints = document.getElementById('quick-multipart-custom-points');
    var pointsSummary = document.getElementById('quick-multipart-points-summary');
    var pointsTotal = document.getElementById('quick-multipart-points-total');
    var pointsWarning = document.getElementById('quick-multipart-points-warning');
    var nextPartIndex = 0;
    var figureURL;

    document.querySelectorAll('a[href="#quick-question"], a[href="#quick-science-templates"]').forEach(function(link) {
        link.addEventListener('click', function() {
            var builder = document.getElementById('quick-question');
            if (builder && builder.tagName === 'DETAILS') {
                builder.hidden = false;
                builder.open = true;
            }
        });
    });
    // folded up again, it goes back behind its button
    $('#quick-question').on('toggle', function() {
        if (!this.open) {
            this.hidden = true;
        }
    });

    function updateTypedFields(container, answerType) {
        $(container).find('[data-quick-types]').each(function() {
            var active = this.dataset.quickTypes.split(' ').includes(answerType);
            this.hidden = !active;
            $(this).find(':input').prop('disabled', !active);
        });
    }

    function fillQuestionFields(prefix, values) {
        for (var field of Object.keys(values)) {
            var input = form.elements.namedItem(prefix + '[' + field + ']');
            if (input.type === 'checkbox') {
                input.checked = values[field] === '1';
            } else {
                input.value = values[field];
            }
        }
    }

    function appendPart(values) {
        var part = partTemplate.content.firstElementChild.cloneNode(true);
        var index = nextPartIndex++;
        var attributes = ['id', 'for', 'name', 'aria-describedby'];
        part.querySelectorAll('[id], [for], [name], [aria-describedby]').forEach(function(element) {
            for (var attribute of attributes) {
                var value = element.getAttribute(attribute);
                if (value && value.includes('__part__')) {
                    element.setAttribute(attribute, value.replace('__part__', index));
                }
            }
        });
        parts.appendChild(part);
        if (values) {
            fillQuestionFields('quickquestion[parts][' + index + ']', values);
        }
        return part;
    }

    function updatePartFields() {
        var count = parts.children.length;
        addPartButton.disabled = count >= 6;
        Array.from(parts.children).forEach(function(part, index) {
            var partTitle = _('Part %d').replace('%d', index + 1);
            part.querySelector('[data-quick-part-title]').textContent = partTitle;
            var visibleTitle = part.querySelector('[data-quick-part-title-display]');
            if (visibleTitle) {
                visibleTitle.textContent = partTitle;
            }
            part.querySelector('[data-quick-remove-part]').disabled = count <= 2;
            updateTypedFields(part, part.querySelector('[data-quick-part-type]').value);
        });
        updatePartPoints();
    }

    function updatePartPoints() {
        var enabled = customPartPoints.checked;
        var totalHundredths = 0;
        var inputsValid = true;
        pointsSummary.hidden = !enabled;
        parts.querySelectorAll('[data-quick-part-points]').forEach(function(input) {
            input.disabled = !enabled;
            input.closest('[data-quick-part-points-row]').hidden = !enabled;
            if (enabled) {
                inputsValid = inputsValid && input.validity.valid;
                totalHundredths += Number.isFinite(input.valueAsNumber) ? Math.round(input.valueAsNumber * 100) : 0;
            }
        });
        var wholeTotal = totalHundredths >= 100 && totalHundredths <= 999800 && totalHundredths % 100 === 0;
        pointsTotal.value = inputsValid ? (totalHundredths / 100).toLocaleString() : '—';
        pointsTotal.setAttribute('aria-invalid', enabled && !wholeTotal ? 'true' : 'false');
        pointsWarning.hidden = !enabled || !inputsValid || wholeTotal;
    }

    function updateFields() {
        updateTypedFields(questionFields, type.value);
        var isMultipart = type.value === 'multipart';
        multipartFields.hidden = !isMultipart;
        multipartFields.disabled = !isMultipart;
        if (isMultipart && parts.children.length === 0) {
            appendPart();
            appendPart();
        }
        updatePartFields();
    }

    function resetParts() {
        parts.replaceChildren();
        nextPartIndex = 0;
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
    customPartPoints.addEventListener('change', updatePartPoints);
    parts.addEventListener('input', function(event) {
        if (event.target.matches('[data-quick-part-points]')) {
            updatePartPoints();
        }
    });
    addPartButton.addEventListener('click', function() {
        var part = appendPart();
        updatePartFields();
        part.querySelector('[data-quick-part-type]').focus();
    });
    parts.addEventListener('change', function(event) {
        if (event.target.matches('[data-quick-part-type]')) {
            updateTypedFields(event.target.closest('fieldset'), event.target.value);
        }
    });
    parts.addEventListener('click', function(event) {
        if (!event.target.matches('[data-quick-remove-part]') || parts.children.length <= 2) { return; }
        var part = event.target.closest('fieldset');
        var neighbor = part.nextElementSibling || part.previousElementSibling;
        part.remove();
        updatePartFields();
        neighbor.querySelector('[data-quick-part-type]').focus();
    });
    figureFile.addEventListener('change', updateFigurePreview);
    figureRemove.addEventListener('click', function() {
        figureFile.value = '';
        document.getElementById('quick-figure-alt').value = '';
        updateFigurePreview();
        figureFile.focus();
    });
    scienceTemplate.addEventListener('change', function() {
        scienceLoad.disabled = !scienceTemplate.value;
    });
    scienceLoad.addEventListener('click', async function() {
        var selected = scienceTemplate.value;
        var template = scienceData[selected];
        if (!template || submit.disabled) { return; }
        submit.disabled = true;
        scienceTemplate.disabled = true;
        scienceLoad.disabled = true;
        try {
            var response = await fetch(template.figure);
            if (!response.ok) { throw new Error('Could not load template figure'); }
            var png = await response.blob();
            var files = new DataTransfer();
            files.items.add(new File([png], template.figure.split('/').pop(), {type: 'image/png'}));
            form.reset();
            resetParts();
            scienceTemplate.value = selected;
            type.value = template.type;
            fillQuestionFields('quickquestion', template.fields);
            if (template.parts) {
                template.parts.forEach(appendPart);
            }
            updateFields();
            figureFile.files = files.files;
            figureFile.closest('details').open = true;
            updateFigurePreview();
            status.textContent = _('Science template loaded.');
        } catch (error) {
            status.textContent = _('Could not load the science template figure.');
        } finally {
            submit.disabled = false;
            scienceTemplate.disabled = false;
            scienceLoad.disabled = !scienceTemplate.value;
        }
    });
    updateFields();
    $(form).on('submit', function(event) {
        event.preventDefault();
        if (submit.disabled) { return; }
        submit.disabled = true;
        saveFirst(function() { // the whole list comes back as the server has it
            var fields = new FormData(form);
            fields.append('lastitemhash', lastitemhash);
            status.textContent = _('Adding question');
            startAdding();
            $.ajax({type: 'POST', url: form.action, data: fields, dataType: 'json', contentType: false, processData: false}).done(function(result) {
                if (result.error) {
                    stopAdding();
                    status.textContent = result.error;
                    return;
                }
                doneadding(result, true);
                var previousType = type.value;
                form.reset();
                resetParts();
                scienceLoad.disabled = true;
                type.value = previousType;
                updateFields();
                updateFigurePreview();
                status.textContent = _('Question added to the assessment.');
            }).fail(function() {
                stopAdding();
                status.textContent = _('Could not add the question.');
            }).always(function() {
                submit.disabled = false;
            });
        }, function() {
            submit.disabled = false;
            status.textContent = _('Not added, because your last change is not saved.');
        });
    });
});
