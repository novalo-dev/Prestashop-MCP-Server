{*
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to obtain
 * it through the world-wide-web, please send an email to
 * contact@novalo.fr so we can send you a copy immediately.
 *
 * @author    Novalo <contact@novalo.fr>
 * @copyright 2026 Novalo
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License v3.0 (AFL-3.0)
 *}

{* Kept inline rather than in a media file: on PrestaShop 9 the settings page is
   rendered by Symfony, where the legacy controller that addJS() would need is a
   proxy without that method. One small script that runs everywhere beats a
   media file that loads on one version out of two. *}
<script type="text/javascript">
    (function () {
        var copied = '{l s='Copied' d='Modules.Somcp.Admin' js=1}';

        // The server switch saves as soon as it moves, like every on/off switch
        // of the back office: a merchant who turns it off in an emergency must
        // not also have to find a Save button in another tab. A switch that
        // belongs to another form names the action it submits.
        // The menu of a row in the assistants list posts its action through
        // the one hidden form, asking first when the action removes.
        document.querySelectorAll('[data-somcp-post]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                var question = link.getAttribute('data-somcp-question');
                if (question && !window.confirm(question)) {
                    return;
                }
                var form = document.getElementById('somcp-assistant-action');
                if (!form) {
                    return;
                }
                form.querySelector('[name="id_row"]').value = link.getAttribute('data-somcp-id');
                var marker = document.createElement('input');
                marker.type = 'hidden';
                marker.name = link.getAttribute('data-somcp-post');
                marker.value = '1';
                form.appendChild(marker);
                form.submit();
            });
        });

        // The images use is offered only for the providers that make
        // images: it follows the provider picked in the form.
        var imageLevel = document.querySelector('[data-somcp-image-level]');
        var providerField = imageLevel ? imageLevel.closest('form').querySelector('[data-somcp-provider-pick]') : null;
        if (providerField && imageLevel) {
            var followProvider = function () {
                var kind = providerField.options.length ? providerField.options[providerField.selectedIndex].getAttribute('data-somcp-kind') : '';
                var offered = imageLevel.getAttribute('data-somcp-image-level').split(' ').indexOf(kind) !== -1;
                // A style, not the hidden attribute: Bootstrap's .radio sets
                // display itself and would win over it.
                imageLevel.style.display = offered ? '' : 'none';
                var radio = imageLevel.querySelector('input');
                if (!offered && radio.checked) {
                    var first = document.querySelector('input[name="somcp_assistant_level"]');
                    first.checked = true;
                    first.dispatchEvent(new Event('change'));
                }
            };
            providerField.addEventListener('change', followProvider);
            followProvider();
        }

        // The link to the console of the provider being added.
        var keyOf = document.querySelector('[data-somcp-key-of]');
        if (keyOf) {
            keyOf.addEventListener('change', function () {
                document.querySelectorAll('[data-somcp-key-link]').forEach(function (link) {
                    link.hidden = link.getAttribute('data-somcp-key-link') !== keyOf.value;
                });
            });
        }

        // The model belongs to a chat assistant only: an image one resolves
        // its own, so the list hides when Images is picked.
        var customRow = providerField ? providerField.closest('form').querySelector('[data-somcp-model-column]') : null;
        var levelRadios = document.querySelectorAll('input[name="somcp_assistant_level"]');
        if (customRow && levelRadios.length) {
            var followLevel = function () {
                var custom = document.querySelector('input[name="somcp_assistant_level"]:checked');
                customRow.style.display = custom && custom.value === 'custom' ? '' : 'none';
            };
            levelRadios.forEach(function (radio) {
                radio.addEventListener('change', followLevel);
            });
            followLevel();
        }

        // The memory block follows its switch, and the key field appears only
        // for a provider marked special (Voyage), which brings its own key.
        var memSwitch = document.querySelectorAll('[data-somcp-memory-switch] input');
        var memBlock = document.querySelector('[data-somcp-memory-block]');
        var memProvider = document.querySelector('[data-somcp-memory-provider]');
        var memKey = document.querySelector('[data-somcp-memory-key]');
        if (memSwitch.length && memBlock) {
            var followMemory = function () {
                var on = document.getElementById('somcp_emb_on');
                var isOn = on && on.checked;
                memBlock.style.display = isOn ? '' : 'none';
                if (memKey) {
                    var opt = memProvider ? memProvider.options[memProvider.selectedIndex] : null;
                    var special = opt && opt.hasAttribute('data-somcp-special');
                    memKey.style.display = isOn && special ? '' : 'none';
                }
            };
            memSwitch.forEach(function (input) {
                input.addEventListener('change', followMemory);
            });
            if (memProvider) {
                memProvider.addEventListener('change', followMemory);
            }
            followMemory();
        }

        // A removal asks first, in the merchant's language.
        document.querySelectorAll('[data-somcp-confirm]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                if (!window.confirm(button.getAttribute('data-somcp-confirm'))) {
                    event.preventDefault();
                }
            });
        });

        document.querySelectorAll('[data-somcp-autosave]').forEach(function (field) {
            var save = function () {
                var form = field.form;
                if (!form) {
                    return;
                }
                var marker = document.createElement('input');
                marker.type = 'hidden';
                marker.name = field.getAttribute('data-somcp-autosave') || 'submitSomcpSettings';
                marker.value = '1';
                form.appendChild(marker);
                form.submit();
            };
            field.addEventListener('change', save);
        });

        // A list a page at a time: the contributor cards marked
        // data-somcp-paged, with the search of their panel when it has one.
        // Without a browser the whole list shows, which is the right thing to
        // fall back to.
        document.querySelectorAll('[data-somcp-pager]').forEach(function (nav) {
            var group = nav.closest('.panel');
            // The grouped tools and prompts lists have a pager of their own, below.
            if (group && group.querySelector('[data-somcp-grouped]')) {
                return;
            }
            var rows = group ? Array.prototype.slice.call(group.querySelectorAll('[data-somcp-paged]')) : [];
            var most = parseInt(nav.getAttribute('data-somcp-pager'), 10) || 5;
            var search = group ? group.querySelector('[data-somcp-search]') : null;
            // Cards in a row that never wraps: a page holds what the row has
            // room for at the width of a card, so a narrow screen shows fewer
            // cards rather than the same number crushed. The room is what the
            // cards that are always there leave.
            var each = parseInt(nav.getAttribute('data-somcp-fit'), 10) || 0;
            var fitting = function () {
                var row = each > 0 && rows.length ? rows[0].parentNode : null;
                if (!row || row.clientWidth === 0) {
                    return most;
                }
                var room = row.clientWidth;
                Array.prototype.forEach.call(row.children, function (child) {
                    if (!child.hasAttribute('data-somcp-paged')) {
                        room -= child.offsetWidth + 8;
                    }
                });

                return Math.max(1, Math.min(most, Math.floor(room / each)));
            };
            var size = fitting();

            // Cards that all fit today may not once the window is narrower:
            // their pager is kept, hidden while it has nothing to do.
            if (rows.length <= size && !search && each === 0) {
                return;
            }

            var count = nav.querySelector('.somcp-tools-count');
            var pattern = count ? count.getAttribute('data-somcp-range') : '';
            var filtered = count ? count.getAttribute('data-somcp-filtered') || '' : '';
            var none = search ? search.getAttribute('data-somcp-none') || '' : '';
            var page = 0;

            var draw = function () {
                // Matched on the text the merchant reads - title, name,
                // publisher, permission - so a search finds what the row says.
                var query = search ? search.value.trim().toLowerCase() : '';
                var shown = rows.filter(function (row) {
                    return query === '' || row.textContent.toLowerCase().indexOf(query) !== -1;
                });
                var pages = Math.max(1, Math.ceil(shown.length / size));
                page = Math.min(page, pages - 1);

                rows.forEach(function (row) {
                    row.hidden = true;
                });
                shown.forEach(function (row, i) {
                    row.hidden = i < page * size || i >= (page + 1) * size;
                });

                if (count) {
                    if (shown.length === 0) {
                        count.textContent = none;
                    } else {
                        count.textContent = pattern
                            .replace('%from%', page * size + 1)
                            .replace('%to%', Math.min((page + 1) * size, shown.length))
                            .replace('%total%', shown.length)
                            + (query !== '' && filtered !== '' ? ' ' + filtered.replace('%all%', rows.length) : '');
                    }
                }

                nav.querySelector('[data-somcp-page="-1"]').disabled = page === 0;
                nav.querySelector('[data-somcp-page="1"]').disabled = page >= pages - 1;
                // A list that fits on one page needs no buttons, unless a search
                // is under way: then the line says how many rows it kept.
                nav.hidden = rows.length <= size && query === '';
            };

            nav.querySelectorAll('[data-somcp-page]').forEach(function (button) {
                button.addEventListener('click', function () {
                    page = Math.max(0, page + parseInt(button.getAttribute('data-somcp-page'), 10));
                    draw();
                });
            });

            if (search) {
                search.addEventListener('input', function () {
                    page = 0;
                    draw();
                });
                // Enter in the search would submit the settings form.
                search.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                });
            }

            if (each > 0) {
                window.addEventListener('resize', function () {
                    var now = fitting();
                    if (now !== size) {
                        size = now;
                        page = 0;
                        draw();
                    }
                });
            }

            draw();
        });

        // A list of host names shown as tags, the way a product's tags are. The
        // original field stays in the form and keeps receiving the list joined
        // by spaces, so the save code and a page without script both see the
        // same value. Built before the inheritance switch below runs, so that
        // switch finds the typing field and disables it along with the rest.
        document.querySelectorAll('input[data-somcp-tags]').forEach(function (source) {
            var box = document.createElement('div');
            var typing = document.createElement('input');
            var suggest = document.querySelector('[data-somcp-tags-suggest="' + source.name + '"]');
            var removeLabel = source.getAttribute('data-somcp-tags-remove') || '';
            var tags = [];

            // The same characters the module keeps when it saves the setting.
            var clean = function (text) {
                return text.toLowerCase().replace(/[^a-z0-9.\-]/g, '');
            };

            var sync = function () {
                source.value = tags.join(' ');
                box.querySelectorAll('.somcp-tag').forEach(function (tag) {
                    tag.remove();
                });
                tags.forEach(function (host, index) {
                    var tag = document.createElement('span');
                    var remove = document.createElement('button');
                    tag.className = 'somcp-tag';
                    tag.textContent = host;
                    remove.type = 'button';
                    remove.className = 'somcp-tag-remove';
                    remove.setAttribute('aria-label', removeLabel + ' ' + host);
                    remove.innerHTML = '&times;';
                    remove.addEventListener('click', function () {
                        if (!source.disabled) {
                            tags.splice(index, 1);
                            sync();
                        }
                    });
                    tag.appendChild(remove);
                    box.insertBefore(tag, typing);
                });
                if (suggest) {
                    suggest.querySelectorAll('[data-somcp-host]').forEach(function (button) {
                        button.hidden = tags.indexOf(button.getAttribute('data-somcp-host')) !== -1;
                    });
                }
            };

            var add = function (text) {
                text.split(/[\s,;]+/).forEach(function (part) {
                    var host = clean(part);
                    if (host !== '' && tags.indexOf(host) === -1) {
                        tags.push(host);
                    }
                });
                sync();
            };

            // Inheritance disables the original field: mirror that on the tags,
            // which are not form fields and would otherwise stay clickable.
            var follow = function () {
                box.classList.toggle('is-disabled', source.disabled);
                typing.disabled = source.disabled;
                if (suggest) {
                    suggest.querySelectorAll('button').forEach(function (button) {
                        button.disabled = source.disabled;
                    });
                }
            };

            box.className = 'somcp-tags form-control';
            typing.type = 'text';
            typing.className = 'somcp-tags-input';
            typing.placeholder = source.getAttribute('data-somcp-tags-placeholder') || '';
            box.appendChild(typing);
            source.type = 'hidden';
            source.parentNode.insertBefore(box, source);

            typing.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ',' || event.key === ' ' || (event.key === 'Tab' && typing.value !== '')) {
                    // Enter would otherwise submit the whole settings form.
                    event.preventDefault();
                    add(typing.value);
                    typing.value = '';
                } else if (event.key === 'Backspace' && typing.value === '' && tags.length) {
                    tags.pop();
                    sync();
                }
            });
            // A host left half typed when the merchant clicks Save is still kept.
            typing.addEventListener('blur', function () {
                add(typing.value);
                typing.value = '';
            });
            typing.addEventListener('paste', function (event) {
                event.preventDefault();
                add((event.clipboardData || window.clipboardData).getData('text'));
            });
            box.addEventListener('click', function (event) {
                if (event.target === box) {
                    typing.focus();
                }
            });

            if (suggest) {
                suggest.querySelectorAll('[data-somcp-host]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        add(button.getAttribute('data-somcp-host'));
                    });
                });
                suggest.hidden = false;
            }

            new MutationObserver(follow).observe(source, { attributes: true, attributeFilter: ['disabled'] });
            add(source.value);
            follow();
        });

        // The sponsor window. The Support us button of the page header is
        // drawn by PrestaShop, which rewrites its id and class and offers no
        // hook of its own, so a click is caught by the address it leads to -
        // the one the window's own button carries, which is left alone. A
        // browser without dialogs follows the link. Escape and a click on the
        // backdrop close it, as anyone expects of a window that only says
        // thank you.
        document.querySelectorAll('[data-somcp-sponsor]').forEach(function (dialog) {
            var own = dialog.querySelector('a[href]');
            var url = own ? own.getAttribute('href') : '';
            if (url && typeof dialog.showModal === 'function') {
                document.addEventListener('click', function (event) {
                    var link = event.target.closest ? event.target.closest('a[href]') : null;
                    if (!link || dialog.contains(link) || link.getAttribute('href') !== url) {
                        return;
                    }
                    event.preventDefault();
                    event.stopPropagation();
                    if (!dialog.open) {
                        dialog.showModal();
                    }
                }, true);
            }

            dialog.querySelectorAll('[data-somcp-sponsor-close]').forEach(function (button) {
                button.addEventListener('click', function () {
                    dialog.close();
                });
            });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) {
                    dialog.close();
                }
            });
        });

        // The preview of a call of the log, and of a conversation of the
        // chatbot. Its link leads to the same page with the window filled:
        // the window is taken from that page and opened here, so the list
        // stays where it is. Close, Escape and a click on the backdrop close
        // it; a link that fails is followed.
        [
            ['somcp-call-dialog', '[data-somcp-call-preview]'],
            ['somcp-chat-dialog', '[data-somcp-chat-preview]']
        ].forEach(function (preview) {
            var callDialog = document.getElementById(preview[0]);
            if (!callDialog || typeof callDialog.showModal !== 'function') {
                return;
            }
            var wire = function () {
                callDialog.querySelectorAll('[data-somcp-dialog-close]').forEach(function (button) {
                    button.addEventListener('click', function (event) {
                        event.preventDefault();
                        callDialog.close();
                    });
                });
            };
            callDialog.addEventListener('click', function (event) {
                if (event.target === callDialog) {
                    callDialog.close();
                }
            });
            wire();
            if (callDialog.hasAttribute('data-somcp-call-open')) {
                callDialog.showModal();
            }
            document.querySelectorAll(preview[1]).forEach(function (link) {
                link.addEventListener('click', function (event) {
                    if (typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') {
                        return;
                    }
                    event.preventDefault();
                    window.fetch(link.href, { credentials: 'same-origin' }).then(function (response) {
                        return response.ok ? response.text() : Promise.reject(new Error('refused'));
                    }).then(function (html) {
                        var fetched = new DOMParser().parseFromString(html, 'text/html').querySelector('#' + preview[0] + ' [data-somcp-call-content]');
                        var content = callDialog.querySelector('[data-somcp-call-content]');
                        if (!fetched || !fetched.children.length || !content) {
                            throw new Error('empty');
                        }
                        content.replaceWith(document.importNode(fetched, true));
                        wire();
                        if (!callDialog.open) {
                            callDialog.showModal();
                        }
                    }).catch(function () {
                        window.location.href = link.href;
                    });
                });
            });
        });

        // The file picker: the button opens the browser's dialog, and the
        // field says what was chosen.
        document.querySelectorAll('[data-nv-file-browse]').forEach(function (button) {
            var input = document.getElementById(button.getAttribute('data-nv-file-browse'));
            var shown = document.querySelector('[data-nv-file-name="' + button.getAttribute('data-nv-file-browse') + '"]');
            if (!input) {
                return;
            }
            button.addEventListener('click', function () {
                input.click();
            });
            input.addEventListener('change', function () {
                if (shown) {
                    shown.value = Array.prototype.map.call(input.files || [], function (file) {
                        return file.name;
                    }).join(', ');
                }
            });
        });

        // A field written once per language: its list shows one language, and
        // every such list of the page follows, as in PrestaShop's own forms.
        document.addEventListener('change', function (event) {
            var pick = event.target;
            if (!pick || !pick.classList || !pick.classList.contains('nv-lang-pick')) {
                return;
            }
            document.querySelectorAll('.nv-lang-field').forEach(function (field) {
                field.hidden = field.getAttribute('data-nv-lang') !== pick.value;
            });
            document.querySelectorAll('.nv-lang-pick').forEach(function (other) {
                other.value = pick.value;
            });
        });

        // The welcome of each kind of page of the shop, on the page Chatbot.
        (function () {
            var form = document.getElementById('somcp-chatbot-settings');
            if (!form) {
                return;
            }
            // The kinds of page: one is shown at a time, with the words its
            // texts may name.
            var pick = form.querySelector('[data-nv-page-pick]');
            var last = null;
            pick.addEventListener('change', function () {
                var known = pick.options[pick.selectedIndex].getAttribute('data-nv-markers').split(' ');
                form.querySelectorAll('[data-nv-page]').forEach(function (page) {
                    page.hidden = page.getAttribute('data-nv-page') !== pick.value;
                });
                form.querySelectorAll('[data-nv-marker]').forEach(function (marker) {
                    marker.hidden = known.indexOf(marker.getAttribute('data-nv-marker')) === -1;
                });
                last = null;
            });
            form.addEventListener('focusin', function (event) {
                if (event.target.closest('[data-nv-page]') && event.target.matches('input, textarea')) {
                    last = event.target;
                }
            });
            form.querySelectorAll('[data-nv-marker]').forEach(function (marker) {
                marker.addEventListener('click', function () {
                    // Where the cursor was, else at the end of the questions.
                    var field = last && last.offsetParent !== null ? last
                        : form.querySelector('[data-nv-page]:not([hidden]) .form-group:last-child .nv-lang-field:not([hidden]) textarea');
                    if (!field || field.disabled) {
                        return;
                    }
                    field.setRangeText(marker.getAttribute('data-nv-mark'), field.selectionStart, field.selectionEnd, 'end');
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                    field.focus();
                });
            });
            // Sixteen kinds of page in every language are many fields, and a
            // server reads a thousand of a form at most: those nobody touched
            // are not sent, and stay as they are.
            form.addEventListener('submit', function () {
                form.querySelectorAll('[name^="SOMCP_CHATBOT_PAGE["]').forEach(function (field) {
                    field.disabled = field.value === field.defaultValue;
                });
            });
        })();

        // The buttons of a product card: the boxes are sent in the order of
        // the rows, so moving a row is all it takes to order them.
        document.querySelectorAll('[data-somcp-card-buttons]').forEach(function (list) {
            var none = list.parentNode.querySelector('[data-somcp-card-none]');
            var ends = function () {
                var rows = list.querySelectorAll('tbody tr');
                rows.forEach(function (row, at) {
                    row.querySelector('[data-somcp-move="up"]').disabled = at === 0;
                    row.querySelector('[data-somcp-move="down"]').disabled = at === rows.length - 1;
                });
            };
            list.addEventListener('click', function (event) {
                var button = event.target.closest('[data-somcp-move]');
                if (!button) {
                    return;
                }
                var row = button.closest('tr');
                if (button.getAttribute('data-somcp-move') === 'up') {
                    if (row.previousElementSibling) {
                        row.parentNode.insertBefore(row, row.previousElementSibling);
                    }
                } else if (row.nextElementSibling) {
                    row.parentNode.insertBefore(row.nextElementSibling, row);
                }
                ends();
                // Moved with the keyboard, the row keeps the focus, on its
                // other arrow once it reached an end.
                (button.disabled ? row.querySelector('[data-somcp-move]:not(:disabled)') : button).focus();
            });
            list.addEventListener('change', function () {
                if (none) {
                    none.hidden = list.querySelector('input:checked') !== null;
                }
            });
            ends();
        });

        // The preview of a model: the chat of the shop, drawn in its frame from
        // the files of the shop and from what the window holds at that moment.
        document.querySelectorAll('iframe[data-nv-chat-preview]').forEach(function (frame) {
            var base;
            try {
                base = JSON.parse(frame.getAttribute('data-nv-chat-preview'));
            } catch (e) {
                return;
            }
            var form = frame.closest('form');
            var dialog = frame.closest('dialog');
            // Beside the fields of a part of the page rather than in the
            // window of a model: it follows what that part says.
            var beside = frame.hasAttribute('data-nv-chat-beside');
            if (!base || !base.files || !form) {
                return;
            }
            var absolute = function (address) {
                return new URL(address, window.location.href).href;
            };
            var value = function (name) {
                // A text written once per language: the one of the language shown.
                var input = form.querySelector('.nv-lang-field:not([hidden]) [name^="' + name + '["]') || form.querySelector('[name="' + name + '"]');
                return input ? input.value : '';
            };
            // The words typed, for the kind of page picked: its own, else those
            // of every page, else the module's, an example for each name.
            var says = function (config) {
                // The one beside the look says what every page says.
                var pick = frame.closest('.nv-preview').querySelector('[data-nv-page-pick]');
                var kind = pick ? pick.value : '';
                var known = pick ? pick.options[pick.selectedIndex].getAttribute('data-nv-markers').split(' ') : ['shop'];
                var filled = function (text) {
                    var missing = false;
                    document.querySelectorAll('[data-nv-marker]').forEach(function (marker) {
                        var mark = marker.getAttribute('data-nv-mark');
                        var name = marker.getAttribute('data-nv-marker');
                        if (text.indexOf(mark) !== -1) {
                            missing = missing || known.indexOf(name) === -1;
                            text = text.split(mark).join(base.names[name] || '');
                        }
                    });
                    return missing ? '' : text.trim();
                };
                var lines = function (text) {
                    return text.split(String.fromCharCode(10)).map(filled).filter(Boolean).slice(0, 4);
                };
                var of = function (field) {
                    return kind === '' ? '' : value('SOMCP_CHATBOT_PAGE[' + kind + '][' + field + ']');
                };
                config.welcome.title = filled(of('title')) || filled(value('SOMCP_CHATBOT_WELCOME_TITLE')) || base.welcome.title;
                config.welcome.text = filled(of('text')) || filled(value('SOMCP_CHATBOT_WELCOME_TEXT')) || base.welcome.text;
                [of('questions'), value('SOMCP_CHATBOT_QUESTIONS')].some(function (typed) {
                    config.welcome.suggestions = lines(typed);
                    return config.welcome.suggestions.length > 0;
                });
                if (!config.welcome.suggestions.length) {
                    config.welcome.suggestions = base.welcome.suggestions;
                }
                config.name = value('SOMCP_CHATBOT_NAME').trim() || base.name;
                config.text.subtitle = filled(value('SOMCP_CHATBOT_SUBTITLE')) || base.text.subtitle;
                config.text.notice = filled(value('SOMCP_CHATBOT_NOTICE')) || base.text.notice;
                var chosen = form.querySelector('[name="SOMCP_CHATBOT_FACE"]:checked');
                if (chosen && chosen.parentNode.querySelector('img')) {
                    config.design.face = chosen.parentNode.querySelector('img').src;
                }
            };
            var timer = null;
            var draw = function () {
                var config = JSON.parse(JSON.stringify(base));
                config.design.face = absolute(base.design.face);
                if (beside) {
                    says(config);
                } else {
                    var label = value('SOMCP_CHATBOT_LABEL').trim();
                    config.design.model = frame.getAttribute('data-nv-chat-model');
                    config.design.colour = value('SOMCP_CHATBOT_COLOUR');
                    config.design.side = value('SOMCP_CHATBOT_SIDE');
                    config.design.label = label !== '' ? label : base.label_default;
                }
                // The buttons ticked on the page, saved or not.
                (config.demo.products || []).forEach(function (product) {
                    product.buttons = Array.prototype.map.call(document.querySelectorAll('[data-somcp-card-buttons] input:checked'), function (box) {
                        return box.value === 'ask' ? { code: box.value, text: config.demo.ask } : { code: box.value };
                    });
                });
                // Written into a script: a closing tag in a word cannot end it.
                var json = JSON.stringify(config).replace(/</g, '\\u003c');
                frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="' + absolute(base.files.css) + '"></head>'
                    + '<body><script>window.somcpChatbot = ' + json + ';</scr' + 'ipt>'
                    + '<script src="' + absolute(base.files.text) + '"></scr' + 'ipt><script src="' + absolute(base.files.chat) + '"></scr' + 'ipt></body></html>';
            };
            var soon = function () {
                window.clearTimeout(timer);
                timer = window.setTimeout(draw, 180);
            };
            form.addEventListener('input', soon);
            if (beside) {
                // A list picked in PrestaShop's own way sends this one alone.
                form.addEventListener('change', soon);
                draw();
            }
            // Drawn when its window opens, not for three windows nobody looks at.
            if (dialog) {
                new MutationObserver(function () {
                    if (dialog.open && !frame.srcdoc) {
                        draw();
                    }
                }).observe(dialog, { attributes: true, attributeFilter: ['open'] });
            }
        });

        // The sketch of a model wears the colour the merchant gave it.
        document.querySelectorAll('[data-nv-colour]').forEach(function (sketch) {
            var colour = sketch.getAttribute('data-nv-colour');
            // No counted repetition in the pattern: Smarty reads braces as a tag.
            if (colour.length === 7 && /^#[0-9a-f]+$/i.test(colour)) {
                sketch.style.setProperty('--nv-model', colour);
            }
        });

        // Windows opened from a link on the page, such as the update details.
        // The link still leads somewhere useful in a browser without dialogs;
        // with one, the click opens the window instead. Escape, a close button
        // or a click on the backdrop close it.
        document.querySelectorAll('[data-somcp-dialog-open]').forEach(function (opener) {
            var dialog = document.getElementById(opener.getAttribute('data-somcp-dialog-open'));
            if (!dialog || typeof dialog.showModal !== 'function') {
                return;
            }
            opener.addEventListener('click', function (event) {
                event.preventDefault();
                if (!dialog.open) {
                    dialog.showModal();
                }
            });
            dialog.querySelectorAll('[data-somcp-dialog-close]').forEach(function (button) {
                button.addEventListener('click', function () {
                    dialog.close();
                });
            });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) {
                    dialog.close();
                }
            });
        });

        // The tools and prompts lists, grouped by scope: a heading row per group
        // carries the group's two switches, then its rows. Each list sits in a
        // window the card of a module opens on that module's rows. Every row
        // stays in the form, hidden rather than removed by a module, a search
        // or a page, so its switches are still posted.
        var allRowsOf = function (table) {
            return Math.max(1, table.querySelectorAll('[data-somcp-row]').length);
        };
        document.querySelectorAll('[data-somcp-grouped]').forEach(function (table) {
            var panel = table.closest('.panel');
            var search = panel ? panel.querySelector('[data-somcp-search]') : null;
            var nothing = panel ? panel.querySelector('[data-somcp-nothing]') : null;
            var groups = Array.prototype.slice.call(table.querySelectorAll('tbody[data-somcp-group]'));
            // Paged by the lines on screen, as a list of the back office is,
            // a group cut by a page showing its heading again on the next one.
            var nav = panel ? panel.querySelector('[data-somcp-pager]') : null;
            var size = nav ? parseInt(nav.getAttribute('data-somcp-pager'), 10) || 30 : allRowsOf(table);
            var counter = nav ? nav.querySelector('.somcp-tools-count') : null;
            var range = counter ? counter.getAttribute('data-somcp-range') || '' : '';
            var filtered = counter ? counter.getAttribute('data-somcp-filtered') || '' : '';
            var page = 0;
            // The groups the merchant opened; every other one shows its
            // heading only.
            var opened = {};
            // The module whose rows the window shows, set by the card that
            // opened it.
            var module = null;
            var dialog = table.closest('dialog');
            var title = dialog ? dialog.querySelector('[data-somcp-list-title]') : null;
            var cards = panel ? Array.prototype.slice.call(panel.querySelectorAll('[data-somcp-publisher]')) : [];

            var cellsOf = function (group, column) {
                return Array.prototype.slice.call(group.querySelectorAll('[data-somcp-row] [data-somcp-column="' + column + '"]'));
            };

            var follow = function (group) {
                ['on', 'chat'].forEach(function (column) {
                    var cells = cellsOf(group, column);
                    // A prompts group follows the switch of the tools group of
                    // the same scope, which sits in the list above.
                    var scope = group.querySelector('[data-somcp-scope="' + column + '"]')
                        || document.querySelector('tbody[data-somcp-group="' + group.getAttribute('data-somcp-group') + '"] [data-somcp-scope="' + column + '"]');
                    // The tools' group switch is a setting of its own: the rows
                    // keep their switch, dimmed while the group is off, since
                    // none of them is offered there until it is back on.
                    if (scope && group.querySelector('[data-somcp-scope]')) {
                        cells.forEach(function (cell) {
                            cell.classList.toggle('nv-dim', !scope.checked);
                        });
                    }
                    // The prompts' group switch only reflects its rows: on when
                    // all are, half when some are.
                    var all = group.querySelector('[data-somcp-all="' + column + '"]');
                    if (all) {
                        var boxes = cells.map(function (cell) {
                            return cell.querySelector('input');
                        }).filter(function (box) {
                            return box !== null;
                        });
                        var on = boxes.filter(function (box) {
                            return box.checked;
                        }).length;
                        all.checked = boxes.length > 0 && on === boxes.length;
                        all.indeterminate = on > 0 && on < boxes.length;
                        all.parentNode.classList.toggle('nv-dim', scope !== null && !scope.checked);
                    }
                });
            };

            var draw = function (anchor) {
                // Matched on the text the merchant reads - group, title, name,
                // publisher - so a search finds what the row says.
                var query = search ? search.value.trim().toLowerCase() : '';
                var kept = [];
                var matched = 0;
                var own = 0;
                groups.forEach(function (group) {
                    var head = group.querySelector('[data-somcp-head]');
                    var rows = Array.prototype.slice.call(group.querySelectorAll('[data-somcp-row]'));
                    var mine = rows.filter(function (row) {
                        return module === null || row.getAttribute('data-somcp-module') === module;
                    });
                    own += mine.length;
                    // A group counts the rows of the module the window shows.
                    var badge = head.querySelector('.badge');
                    if (badge) {
                        badge.textContent = mine.length;
                    }
                    // The group's name and scope only: the caret's icon is a
                    // word too, which every group would match.
                    var named = Array.prototype.map.call(head.querySelectorAll('td:first-child strong, td:first-child small'), function (part) {
                        return part.textContent;
                    }).join(' ').toLowerCase();
                    var whole = query !== '' && named.indexOf(query) !== -1;
                    var hits = mine.filter(function (row) {
                        return query === '' || whole || row.textContent.toLowerCase().indexOf(query) !== -1;
                    });
                    if (hits.length > 0) {
                        kept.push({ group: group, rows: rows, hits: hits });
                        matched += hits.length;
                    } else {
                        // Each row says whether it shows, whatever its group.
                        group.hidden = true;
                        rows.forEach(function (row) {
                            row.hidden = true;
                        });
                    }
                });

                // A folded group is one line, its heading; an open one a line
                // per tool it shows. A search opens every group it finds a
                // tool in, or the merchant would not see what matched.
                var lines = [];
                kept.forEach(function (entry) {
                    entry.unfolded = query !== '' || opened[entry.group.getAttribute('data-somcp-group')] === true;
                    if (entry.unfolded) {
                        entry.hits.forEach(function (row) {
                            lines.push({ entry: entry, row: row, tools: 1 });
                        });
                    } else {
                        lines.push({ entry: entry, row: null, tools: entry.hits.length });
                    }
                });
                var pages = Math.max(1, Math.ceil(lines.length / size));
                // The page of the group just opened or folded, so it stays
                // in front of the merchant who clicked it.
                if (anchor) {
                    for (var i = 0; i < lines.length; i++) {
                        if (lines[i].entry.group === anchor) {
                            page = Math.floor(i / size);
                            break;
                        }
                    }
                }
                page = Math.min(page, pages - 1);
                var onPage = lines.slice(page * size, (page + 1) * size);
                // The tools a page holds, those of a folded group included.
                var first = 1;
                lines.slice(0, page * size).forEach(function (line) {
                    first += line.tools;
                });
                var last = first - 1;
                onPage.forEach(function (line) {
                    last += line.tools;
                });
                kept.forEach(function (entry) {
                    var shown = onPage.filter(function (line) {
                        return line.entry === entry;
                    });
                    entry.rows.forEach(function (row) {
                        row.hidden = !shown.some(function (line) {
                            return line.row === row;
                        });
                    });
                    entry.group.hidden = shown.length === 0;
                    var caret = entry.group.querySelector('[data-somcp-expand]');
                    if (caret) {
                        caret.setAttribute('aria-expanded', entry.unfolded ? 'true' : 'false');
                    }
                });

                if (nothing) {
                    nothing.textContent = search ? search.getAttribute('data-somcp-none') || '' : '';
                    nothing.hidden = kept.length > 0;
                }
                if (nav) {
                    if (counter) {
                        counter.textContent = matched === 0 ? '' : range
                            .replace('%from%', first)
                            .replace('%to%', last)
                            .replace('%total%', matched)
                            + (query !== '' && filtered !== '' ? ' ' + filtered.replace('%all%', own) : '');
                    }
                    nav.querySelector('[data-somcp-page="-1"]').disabled = page === 0;
                    nav.querySelector('[data-somcp-page="1"]').disabled = page >= pages - 1;
                    nav.hidden = lines.length <= size && query === '';
                }
            };

            // A card's button opens the window on the rows of its module, from
            // the first page, without a search and with its groups folded.
            var open = function (card) {
                module = card.getAttribute('data-somcp-publisher');
                page = 0;
                opened = {};
                if (search) {
                    search.value = '';
                }
                if (title) {
                    var name = card.querySelector('.somcp-publisher-name strong');
                    title.textContent = name ? name.textContent.trim() : '';
                }
                draw();
                if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
                    dialog.showModal();
                }
            };
            if (dialog) {
                dialog.querySelectorAll('[data-somcp-dialog-close]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        dialog.close();
                    });
                });
                dialog.addEventListener('click', function (event) {
                    if (event.target === dialog) {
                        dialog.close();
                    }
                });
            }
            cards.forEach(function (card) {
                var manage = card.querySelector('[data-somcp-manage]');
                if (manage) {
                    manage.addEventListener('click', function () {
                        open(card);
                    });
                }
                // The switch of a module holds back all its rows, which keep
                // their own switches, dimmed until it is on again.
                var toggle = card.querySelector('.nv-toggle');
                var dim = function () {
                    var folder = card.getAttribute('data-somcp-publisher');
                    table.querySelectorAll('[data-somcp-row]').forEach(function (row) {
                        if (row.getAttribute('data-somcp-module') === folder) {
                            row.classList.toggle('somcp-module-off', !toggle.checked);
                        }
                    });
                };
                if (toggle) {
                    toggle.addEventListener('change', dim);
                    dim();
                }
            });

            if (nav) {
                nav.querySelectorAll('[data-somcp-page]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        page = Math.max(0, page + parseInt(button.getAttribute('data-somcp-page'), 10));
                        draw();
                    });
                });
            }

            groups.forEach(function (group) {
                // The whole name of a group opens it, the caret being the
                // control a keyboard reaches; its click bubbles up here too.
                var name = group.querySelector('[data-somcp-head] > td');
                if (name) {
                    name.addEventListener('click', function () {
                        var key = group.getAttribute('data-somcp-group');
                        var unfold = opened[key] !== true;
                        // A click during a search leaves the search for the
                        // whole list, with this group open where it sits.
                        if (search && search.value.trim() !== '') {
                            search.value = '';
                            unfold = true;
                        }
                        opened[key] = unfold;
                        draw(group);
                    });
                }
                group.querySelectorAll('[data-somcp-all]').forEach(function (all) {
                    all.addEventListener('change', function () {
                        cellsOf(group, all.getAttribute('data-somcp-all')).forEach(function (cell) {
                            var box = cell.querySelector('input');
                            if (box && !box.disabled) {
                                box.checked = all.checked;
                            }
                        });
                        follow(group);
                    });
                });
                group.addEventListener('change', function (event) {
                    if (!event.target.hasAttribute('data-somcp-all')) {
                        follow(group);
                    }
                });
                follow(group);
            });

            if (search) {
                search.addEventListener('input', function () {
                    page = 0;
                    draw();
                });
                // Enter in the search would submit the settings form.
                search.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                });
            }
            // A group switched in the tools list changes the prompts groups
            // of the same scope too.
            document.addEventListener('change', function (event) {
                if (event.target.hasAttribute && event.target.hasAttribute('data-somcp-scope')) {
                    groups.forEach(follow);
                }
            });
            draw();
        });

        // A prompt needs the groups of the tools it guides: switching one of
        // them off in the tools list greys the prompt in that column at once,
        // as the server does once the page is saved. A scope with no switch
        // on the page keeps what the server said.
        (function () {
            var switches = document.querySelectorAll('[data-somcp-scope]');
            var rows = document.querySelectorAll('[data-somcp-needs]');
            if (switches.length === 0 || rows.length === 0) {
                return;
            }
            var refresh = function () {
                rows.forEach(function (row) {
                    var needs = row.getAttribute('data-somcp-needs').split(' ').filter(function (scope) {
                        return scope !== '';
                    });
                    ['on', 'chat'].forEach(function (column) {
                        var cell = row.querySelector('[data-somcp-column="' + column + '"]');
                        if (!cell) {
                            return;
                        }
                        var known = false;
                        var held = needs.some(function (scope) {
                            var box = document.querySelector('[data-somcp-group="' + scope + '"] [data-somcp-scope="' + column + '"]');
                            known = known || box !== null;
                            return box !== null && !box.checked;
                        });
                        if (!known) {
                            return;
                        }
                        cell.classList.toggle('nv-dim', held);
                        var label = cell.querySelector('[data-somcp-held]');
                        if (label) {
                            label.hidden = !held;
                        }
                    });
                });
            };
            switches.forEach(function (box) {
                box.addEventListener('change', refresh);
            });
            refresh();
        }());

        // A setting that inherits from the level above is shown but not editable:
        // its value does not belong to this level, and it is not submitted either
        // - the module removes the row instead of writing what was on screen.
        // A setting is its form group, a block marked data-somcp-setting when
        // it spans several groups, or the whole panel for the tool and prompt
        // lists, which have one panel each and no form group.
        document.querySelectorAll('[data-somcp-own]').forEach(function (box) {
            var group = box.closest('[data-somcp-setting], .form-group, .panel');
            if (!group) {
                return;
            }

            // The blocks elsewhere in the form that follow this box too.
            var name = box.getAttribute('data-somcp-own');
            var groups = [group].concat(box.form ? Array.prototype.slice.call(box.form.querySelectorAll('[data-somcp-setting-of="' + name + '"]')) : []);

            var apply = function () {
                groups.forEach(function (part) {
                    part.querySelectorAll('input, select, textarea').forEach(function (field) {
                        // What only filters or turns the pages of the screen
                        // stays usable on an inherited setting.
                        if (field === box || field.hasAttribute('data-somcp-search') || field.hasAttribute('data-nv-page-pick')
                            || field.classList.contains('nv-lang-pick')) {
                            return;
                        }
                        // A setting inside this one with a box of its own
                        // follows that one.
                        var inner = field.closest('[data-somcp-setting], .form-group');
                        if (inner && inner !== part && part.contains(inner) && inner.querySelector('[data-somcp-own]')) {
                            return;
                        }
                        // A field the server greys for a reason of its own
                        // stays greyed whatever the box says, and so does the
                        // list of models of a provider that is not chosen.
                        field.disabled = !box.checked || field.hasAttribute('data-somcp-locked')
                            || (field.hasAttribute('data-somcp-models') && field.hidden);
                    });
                });
            };

            box.addEventListener('change', apply);
            apply();
        });

        // The assistants of a level: checking the box copies those inherited
        // here at once, unchecking it removes this level's after a question,
        // since their keys go with them.
        document.querySelectorAll('[data-somcp-assistants-own]').forEach(function (box) {
            box.addEventListener('change', function () {
                if (!box.checked && !window.confirm(box.getAttribute('data-somcp-question'))) {
                    box.checked = true;
                    return;
                }
                box.form.submit();
            });
        });

        // The pairing of a local assistant checks itself: every few seconds
        // it asks where the relay stands, and once that moved on - linked,
        // then models found - the page is drawn again at the new step. The
        // wait for models gives up after a few minutes, with Retry to start
        // it again; an expired code has its own Retry, a new code.
        var pairing = document.querySelector('[data-somcp-relay-status]');
        if (pairing) {
            var stage = pairing.getAttribute('data-somcp-relay-stage');
            var statusUrl = pairing.getAttribute('data-somcp-relay-status');
            var aiStep = pairing.querySelector('[data-somcp-relay-ai]');
            var retry = pairing.querySelector('[data-somcp-relay-retry]');
            var gaveUp = pairing.querySelector('[data-somcp-relay-gaveup]');
            var waiting = pairing.querySelector('[data-somcp-relay-waiting]');
            var timer = null;
            var stopAt = 0;
            var check = function () {
                if (stopAt && Date.now() > stopAt) {
                    clearInterval(timer);
                    timer = null;
                    if (aiStep) { aiStep.className = 'is-failed'; }
                    if (waiting) { waiting.hidden = true; }
                    if (gaveUp) { gaveUp.hidden = false; }
                    if (retry) { retry.hidden = false; }
                    return;
                }
                fetch(statusUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (response) { return response.json(); })
                    .then(function (answer) {
                        if (answer && answer.stage && answer.stage !== stage) {
                            window.location.reload();
                        }
                    })
                    .catch(function () {});
            };
            var start = function () {
                // The code waits until it expires, which the server reports;
                // the models are waited for five minutes.
                stopAt = stage === 'wait' ? Date.now() + 5 * 60 * 1000 : 0;
                if (aiStep && stage === 'wait') { aiStep.className = 'is-checking'; }
                if (waiting) { waiting.hidden = false; }
                if (gaveUp) { gaveUp.hidden = true; }
                if (retry) { retry.hidden = true; }
                if (!timer) { timer = setInterval(check, 3000); }
                check();
            };
            if (stage === 'code' || stage === 'wait') {
                start();
            }
            if (retry) {
                retry.addEventListener('click', start);
            }
        }

        document.querySelectorAll('[data-somcp-copy]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();

                var field = document.getElementById(button.getAttribute('data-somcp-copy'));
                if (!field) {
                    return;
                }

                var label = button.innerHTML;
                var done = function () {
                    button.innerHTML = copied;
                    setTimeout(function () { button.innerHTML = label; }, 1500);
                };

                // execCommand is the fallback: the clipboard API needs a secure
                // context, and a shop opened over plain HTTP has none.
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(field.value).then(done);
                } else {
                    field.select();
                    document.execCommand('copy');
                    done();
                }
            });
        });
    })();

    // The models offered are those of the provider chosen beside them: one
    // list per provider is on the page, and only the one shown is sent.
    (function () {
        document.querySelectorAll('[data-somcp-models-of]').forEach(function (group) {
            var provider = group.querySelector('[data-somcp-provider-pick]');
            provider.addEventListener('change', function () {
                group.querySelectorAll('[data-somcp-models]').forEach(function (list) {
                    var chosen = list.getAttribute('data-somcp-models') === provider.value;
                    list.hidden = !chosen;
                    list.disabled = !chosen;
                    // The model of the provider before is not one of this
                    // one's.
                    list.value = '';
                });
            });
        });
        // A list that is empty or a day old is asked for now, once per
        // provider for all the places it shows: the page is there first, and
        // nothing has to be saved to see the models.
        var asked = {};
        document.querySelectorAll('[data-somcp-ask-models]').forEach(function (list) {
            var url = list.getAttribute('data-somcp-ask-models');
            (asked[url] = asked[url] || []).push(list);
        });
        Object.keys(asked).forEach(function (url) {
            var busy = function (on) {
                asked[url].forEach(function (list) { list.setAttribute('aria-busy', on ? 'true' : 'false'); });
            };
            busy(true);
            fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (response) { return response.json(); })
                .then(function (answer) {
                    busy(false);
                    // Nothing came back: the list kept stays offered.
                    if (!answer || !Array.isArray(answer.models) || !answer.models.length) { return; }
                    asked[url].forEach(function (list) {
                        var chosen = list.value;
                        while (list.options.length > 1) { list.remove(1); }
                        answer.models.forEach(function (model) { list.add(new Option(model, model)); });
                        list.value = answer.models.indexOf(chosen) !== -1 ? chosen : '';
                    });
                })
                .catch(function () { busy(false); });
        });
    })();
</script>
