/**
 * Image editor of the media show page: crop, rotate and flip on a canvas, the result is uploaded as a new media.
 */
(function (root) {
    'use strict';

    /**
     * The selection between the fixed corner (anchor) and the pointer, kept inside the picture.
     * The ratio is width / height, 0 means free.
     */
    function selectionRect(anchor, point, ratio, width, height) {
        var toLeft = point.x < anchor.x;
        var toTop = point.y < anchor.y;
        var maxWidth = toLeft ? anchor.x : width - anchor.x;
        var maxHeight = toTop ? anchor.y : height - anchor.y;
        var w = Math.abs(point.x - anchor.x);
        var h = Math.abs(point.y - anchor.y);

        if (ratio) {
            w = Math.max(w, h * ratio);
            w = Math.min(w, maxWidth, maxHeight * ratio);
            h = w / ratio;
        } else {
            w = Math.min(w, maxWidth);
            h = Math.min(h, maxHeight);
        }

        return {x: toLeft ? anchor.x - w : anchor.x, y: toTop ? anchor.y - h : anchor.y, w: w, h: h};
    }

    /** Where a point of a width x height picture gets by the operation. */
    function transformPoint(point, operation, width, height) {
        switch (operation) {
            case 'rotate-right':
                return {x: height - point.y, y: point.x};
            case 'rotate-left':
                return {x: point.y, y: width - point.x};
            case 'flip-horizontal':
                return {x: width - point.x, y: point.y};
            case 'flip-vertical':
                return {x: point.x, y: height - point.y};
        }

        return point;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {selectionRect: selectionRect, transformPoint: transformPoint};
    }

    if (!root.document) {
        return;
    }

    function init(editor) {
        var canvas = editor.querySelector('canvas');
        var stage = editor.querySelector('.hg-image-editor__stage');
        var box = editor.querySelector('.hg-image-editor__selection');
        var message = editor.querySelector('.hg-image-editor__message');
        var sizeInfo = editor.querySelector('.hg-image-editor__size');
        var ratioSelect = editor.querySelector('[data-editor-ratio]');
        var saveButton = editor.querySelector('[data-editor-action="save"]');
        var marker = editor.querySelector('.hg-image-editor__focus');
        var focusButton = editor.querySelector('[data-editor-action="focus"]');
        var canCreate = editor.getAttribute('data-can-create') === '1';
        var canEdit = editor.getAttribute('data-can-edit') === '1';
        var original = null;
        // the focus point in the pixels of the current picture
        var focus = null;
        var focusChanged = false;
        var focusMode = false;
        var modified = false;
        var saving = false;
        var selection = null;
        var drag = null;

        function showMessage(text) {
            message.textContent = text || '';
            message.style.display = text ? 'block' : 'none';
        }

        /** A modified picture becomes a new media, an untouched one only gets the focus point. */
        function updateSaveButton() {
            var isNew = modified || !!selection;
            saveButton.textContent = editor.getAttribute(isNew ? 'data-label-new' : 'data-label-focus');
            saveButton.disabled = saving || !original || (isNew ? !canCreate : !(focusChanged && canEdit));
        }

        function setFocus(point) {
            focus = point;
            marker.style.display = focus ? 'block' : 'none';
            if (focus) {
                marker.style.left = 100 * focus.x / canvas.width + '%';
                marker.style.top = 100 * focus.y / canvas.height + '%';
            }
            editor.querySelector('[data-editor-action="focus-remove"]').disabled = !focus;
            updateSaveButton();
        }

        function setFocusMode(active) {
            focusMode = active;
            focusButton.classList.toggle('active', active);
            focusButton.setAttribute('aria-pressed', active ? 'true' : 'false');
        }

        function originalFocus() {
            var x = parseFloat(editor.getAttribute('data-focus-x'));
            var y = parseFloat(editor.getAttribute('data-focus-y'));

            return isNaN(x) || isNaN(y) ? null : {x: x * original.naturalWidth / 100, y: y * original.naturalHeight / 100};
        }

        function ratio() {
            if (ratioSelect.value === 'original') {
                return canvas.width / canvas.height;
            }

            return parseFloat(ratioSelect.value) || 0;
        }

        function setSelection(rect) {
            selection = rect && rect.w >= 1 && rect.h >= 1 ? rect : null;
            box.style.display = selection ? 'block' : 'none';
            if (selection) {
                box.style.left = 100 * selection.x / canvas.width + '%';
                box.style.top = 100 * selection.y / canvas.height + '%';
                box.style.width = 100 * selection.w / canvas.width + '%';
                box.style.height = 100 * selection.h / canvas.height + '%';
            }

            var size = selection || {w: canvas.width, h: canvas.height};
            sizeInfo.textContent = Math.round(size.w) + ' × ' + Math.round(size.h) + ' px';
            updateSaveButton();
        }

        /** Replaces the picture with a new one of the given size, drawn by the callback. */
        function redraw(width, height, draw) {
            var buffer = document.createElement('canvas');
            buffer.width = width;
            buffer.height = height;
            draw(buffer.getContext('2d'));

            canvas.width = width;
            canvas.height = height;
            canvas.getContext('2d').drawImage(buffer, 0, 0);
            setSelection(null);
        }

        function reset() {
            redraw(original.naturalWidth, original.naturalHeight, function (context) {
                context.drawImage(original, 0, 0);
            });
            modified = false;
            focusChanged = false;
            setFocusMode(false);
            setFocus(originalFocus());
        }

        function load() {
            if (original) {
                reset();

                return;
            }

            var image = new Image();
            showMessage('');
            saveButton.disabled = true;
            image.onload = function () {
                original = image;
                reset();
            };
            image.onerror = function () {
                showMessage(editor.getAttribute('data-load-error'));
            };
            var src = editor.getAttribute('data-src');
            // a picture of another host (a bucket) can be read back from the canvas only if it was asked for with CORS;
            // the query keeps the browser from using the copy it has cached without it
            if (/^https?:\/\//.test(src)) {
                image.crossOrigin = 'anonymous';
                src += (src.indexOf('?') === -1 ? '?' : '&') + 'editor=1';
            }
            image.src = src;
        }

        function crop() {
            if (!selection) {
                return;
            }

            var x = Math.round(selection.x);
            var y = Math.round(selection.y);
            var width = Math.max(1, Math.min(Math.round(selection.w), canvas.width - x));
            var height = Math.max(1, Math.min(Math.round(selection.h), canvas.height - y));

            var point = focus && {x: focus.x - x, y: focus.y - y};
            modified = true;
            redraw(width, height, function (context) {
                context.drawImage(canvas, x, y, width, height, 0, 0, width, height);
            });
            // a point cut off the picture is dropped
            setFocus(point && point.x >= 0 && point.y >= 0 && point.x <= width && point.y <= height ? point : null);
        }

        function rotate(direction) {
            var point = focus && transformPoint(focus, direction < 0 ? 'rotate-left' : 'rotate-right', canvas.width, canvas.height);
            modified = true;
            redraw(canvas.height, canvas.width, function (context) {
                context.translate(canvas.height / 2, canvas.width / 2);
                context.rotate(direction * Math.PI / 2);
                context.drawImage(canvas, -canvas.width / 2, -canvas.height / 2);
            });
            setFocus(point);
        }

        function flip(horizontal) {
            var point = focus && transformPoint(focus, horizontal ? 'flip-horizontal' : 'flip-vertical', canvas.width, canvas.height);
            modified = true;
            redraw(canvas.width, canvas.height, function (context) {
                context.translate(horizontal ? canvas.width : 0, horizontal ? 0 : canvas.height);
                context.scale(horizontal ? -1 : 1, horizontal ? 1 : -1);
                context.drawImage(canvas, 0, 0);
            });
            setFocus(point);
        }

        function failed(text) {
            showMessage(text || editor.getAttribute('data-save-error'));
            saving = false;
            updateSaveButton();
        }

        function send(url, data) {
            data.append('_token', editor.getAttribute('data-token'));
            if (focus) {
                data.append('focusX', 100 * focus.x / canvas.width);
                data.append('focusY', 100 * focus.y / canvas.height);
            }

            fetch(url, {method: 'POST', body: data, credentials: 'same-origin'})
                .then(function (response) {
                    return response.json().then(function (result) {
                        if (!response.ok || !result.url) {
                            failed(result.error);

                            return;
                        }

                        root.location.href = result.url;
                    });
                })
                .catch(function () {
                    failed();
                });
        }

        function save() {
            crop();
            showMessage('');
            saving = true;
            updateSaveButton();

            if (!modified) {
                send(editor.getAttribute('data-focus-url'), new FormData());

                return;
            }

            canvas.toBlob(function (blob) {
                if (!blob) {
                    failed();

                    return;
                }

                var data = new FormData();
                data.append('image', blob, 'image');
                send(editor.getAttribute('data-save-url'), data);
            }, editor.getAttribute('data-type'), 0.92);
        }

        /** The pointer position in the pixels of the picture. */
        function position(event) {
            var bounds = canvas.getBoundingClientRect();

            return {
                x: Math.max(0, Math.min(canvas.width, (event.clientX - bounds.left) * canvas.width / bounds.width)),
                y: Math.max(0, Math.min(canvas.height, (event.clientY - bounds.top) * canvas.height / bounds.height))
            };
        }

        stage.addEventListener('pointerdown', function (event) {
            if (!original || event.button !== 0) {
                return;
            }

            var point = position(event);
            var handle = event.target.getAttribute('data-handle');
            if (focusMode) {
                drag = {focus: true};
                focusChanged = true;
                setFocus(point);
            } else if (handle && selection) {
                // the corner opposite to the dragged one stays
                drag = {anchor: {
                    x: handle.indexOf('w') === -1 ? selection.x : selection.x + selection.w,
                    y: handle.indexOf('n') === -1 ? selection.y : selection.y + selection.h
                }};
            } else if (event.target === box) {
                drag = {offset: {x: point.x - selection.x, y: point.y - selection.y}};
            } else {
                drag = {anchor: point};
                setSelection(null);
            }

            stage.setPointerCapture(event.pointerId);
            event.preventDefault();
        });

        stage.addEventListener('pointermove', function (event) {
            if (!drag) {
                return;
            }

            var point = position(event);
            if (drag.focus) {
                setFocus(point);
            } else if (drag.anchor) {
                setSelection(selectionRect(drag.anchor, point, ratio(), canvas.width, canvas.height));
            } else {
                setSelection({
                    x: Math.max(0, Math.min(canvas.width - selection.w, point.x - drag.offset.x)),
                    y: Math.max(0, Math.min(canvas.height - selection.h, point.y - drag.offset.y)),
                    w: selection.w,
                    h: selection.h
                });
            }
        });

        ['pointerup', 'pointercancel'].forEach(function (type) {
            stage.addEventListener(type, function () {
                drag = null;
            });
        });

        ratioSelect.addEventListener('change', function () {
            var value = ratio();
            if (!original || !value) {
                return;
            }

            setFocusMode(false);

            // the largest centred selection of the ratio
            var width = Math.min(canvas.width, canvas.height * value);
            var height = width / value;
            setSelection({x: (canvas.width - width) / 2, y: (canvas.height - height) / 2, w: width, h: height});
        });

        var actions = {
            crop: crop,
            'rotate-left': function () { rotate(-1); },
            'rotate-right': function () { rotate(1); },
            'flip-horizontal': function () { flip(true); },
            'flip-vertical': function () { flip(false); },
            focus: function () {
                setSelection(null);
                setFocusMode(!focusMode);
            },
            'focus-remove': function () {
                focusChanged = true;
                setFocus(null);
            },
            reset: reset,
            save: save
        };

        editor.addEventListener('click', function (event) {
            var button = event.target.closest('[data-editor-action]');
            if (button && original) {
                actions[button.getAttribute('data-editor-action')]();
            }
        });

        return load;
    }

    var editor = document.querySelector('.js-hg-image-editor');
    if (editor) {
        var load = init(editor);
        // the opening buttons are printed twice on the page
        document.addEventListener('click', function (event) {
            if (event.target.closest('[data-target="#' + editor.id + '"]')) {
                load();
            }
        });
    }
})(typeof window !== 'undefined' ? window : {});
