/**
 * BlueInk Blog Platform — Refined Editorial Client-Side Scripts
 * Pure Vanilla JavaScript (ES6+) | Respects prefers-reduced-motion
 */

document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* 1. Sticky glass header elevation on scroll */
    const header = document.getElementById('siteHeader');
    if (header) {
        const updateHeaderShadow = () => {
            header.classList.toggle('scrolled', window.scrollY > 8);
        };
        updateHeaderShadow();
        window.addEventListener('scroll', updateHeaderShadow, { passive: true });
    }

    /* 2. Mobile navigation menu toggle */
    const mobileToggle = document.getElementById('mobileToggle');
    const siteNav = document.getElementById('siteNav');
    if (mobileToggle && siteNav) {
        mobileToggle.addEventListener('click', () => {
            const isOpen = siteNav.classList.toggle('open');
            mobileToggle.classList.toggle('open', isOpen);
            mobileToggle.setAttribute('aria-expanded', String(isOpen));
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 768) {
                siteNav.classList.remove('open');
                mobileToggle.classList.remove('open');
                mobileToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    /* 3. Dismissible flash alerts + auto-hide for success/info */
    document.querySelectorAll('[data-flash]').forEach((alertEl) => {
        const closeBtn = alertEl.querySelector('.alert-close');
        const removeAlert = () => {
            alertEl.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
            alertEl.style.opacity = '0';
            alertEl.style.transform = 'translateY(-6px)';
            setTimeout(() => alertEl.remove(), 260);
        };

        if (closeBtn) closeBtn.addEventListener('click', removeAlert);
        if (alertEl.classList.contains('alert-success') || alertEl.classList.contains('alert-info')) {
            setTimeout(removeAlert, 6000);
        }
    });

    /* 4. Password visibility toggle buttons */
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
            btn.innerHTML = isPassword
                ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>'
                : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        });
    });

    /* 5. Password strength indicator */
    const regPassword = document.getElementById('registerPassword');
    const strengthFill = document.getElementById('strengthFill');
    const strengthLabel = document.getElementById('strengthLabel');
    if (regPassword && strengthFill && strengthLabel) {
        const evaluateStrength = (value) => {
            if (!value) return { width: '0%', color: '#383B40', text: '' };
            let score = 0;
            if (value.length >= 8) score++;
            if (/[A-Z]/.test(value) && /[a-z]/.test(value)) score++;
            if (/\d/.test(value)) score++;
            if (/[^A-Za-z0-9]/.test(value)) score++;

            if (score <= 1) return { width: '25%', color: '#A7A9AD', text: 'Weak' };
            if (score === 2) return { width: '50%', color: '#c4a64b', text: 'Fair' };
            if (score === 3) return { width: '75%', color: '#FFC928', text: 'Good' };
            return { width: '100%', color: '#EFEFEF', text: 'Strong' };
        };

        regPassword.addEventListener('input', () => {
            const result = evaluateStrength(regPassword.value);
            strengthFill.style.width = result.width;
            strengthFill.style.background = result.color;
            strengthLabel.textContent = result.text;
            strengthLabel.style.color = result.text ? result.color : '#A7A9AD';
        });
    }

    /* 6. Live character counters */
    document.querySelectorAll('[data-char-target]').forEach((input) => {
        const targetEl = document.getElementById(input.getAttribute('data-char-target'));
        const max = Number(input.getAttribute('maxlength') || 0);
        if (!targetEl) return;

        const updateCount = () => {
            const len = input.value.length;
            targetEl.textContent = max > 0 ? `${len} / ${max}` : `${len} chars`;
        };
        updateCount();
        input.addEventListener('input', updateCount);
    });

    /* 7. Custom Delete Confirmation Modal (posts & comments/moderation) */
    const modal = document.getElementById('deleteModal');
    const modalTitle = document.getElementById('deleteModalTitle');
    const modalMessage = document.getElementById('deleteModalMessage');
    const confirmBtn = document.getElementById('deleteModalConfirm');
    const cancelBtn = document.getElementById('deleteModalCancel');
    let pendingForm = null;
    let lastTriggerEl = null;

    const closeModal = () => {
        if (!modal) return;
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        pendingForm = null;
        if (lastTriggerEl && typeof lastTriggerEl.focus === 'function') {
            lastTriggerEl.focus();
            lastTriggerEl = null;
        }
    };

    if (modal && confirmBtn && cancelBtn) {
        document.querySelectorAll('form[data-confirm-delete]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (form.dataset.confirmed === 'true') return;
                event.preventDefault();
                pendingForm = form;
                lastTriggerEl = event.submitter || document.activeElement;

                const customTitle = form.getAttribute('data-confirm-title');
                const customBody = form.getAttribute('data-confirm-body');
                const customLabel = form.getAttribute('data-confirm-label');
                const postTitle = form.getAttribute('data-post-title') || 'this blog post';

                if (modalTitle) modalTitle.textContent = customTitle || 'Delete this blog post?';
                if (modalMessage) {
                    modalMessage.textContent = customBody
                        || `Are you sure you want to permanently delete "${postTitle}"? All comments on this post will also be removed.`;
                }
                confirmBtn.textContent = customLabel || 'Yes, Delete Post';

                modal.hidden = false;
                modal.setAttribute('aria-hidden', 'false');
                cancelBtn.focus();
            });
        });

        confirmBtn.addEventListener('click', () => {
            if (!pendingForm) return;
            const formToSubmit = pendingForm;
            formToSubmit.dataset.confirmed = 'true';
            closeModal();
            formToSubmit.submit();
        });

        cancelBtn.addEventListener('click', closeModal);
        modal.addEventListener('click', (event) => {
            if (event.target === modal) closeModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) closeModal();
        });
    }

    /* 8. Client-side check for main comment box */
    const commentForm = document.getElementById('commentForm');
    const commentInput = document.getElementById('commentInput');
    const commentError = document.getElementById('commentClientError');
    if (commentForm && commentInput) {
        commentForm.addEventListener('submit', (event) => {
            const text = commentInput.value.trim();
            if (text.length < 2) {
                event.preventDefault();
                commentInput.classList.add('is-invalid');
                if (commentError) {
                    commentError.textContent = 'Please enter a comment of at least 2 characters.';
                    commentError.hidden = false;
                }
                commentInput.focus();
            } else {
                commentInput.classList.remove('is-invalid');
                if (commentError) commentError.hidden = true;
            }
        });

        commentInput.addEventListener('input', () => {
            if (commentInput.value.trim().length >= 2) {
                commentInput.classList.remove('is-invalid');
                if (commentError) commentError.hidden = true;
            }
        });
    }

    /* 9. Inline Reply & Edit comment form toggles */
    document.querySelectorAll('[data-toggle-panel]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-panel');
            const panel = targetId ? document.getElementById(targetId) : null;
            if (!panel) return;

            const willOpen = panel.hidden;
            const container = btn.closest('.comment-content');
            if (container) {
                container.querySelectorAll(':scope > .inline-comment-form').forEach((f) => {
                    f.hidden = true;
                });
            }

            panel.hidden = !willOpen;
            if (willOpen) {
                const ta = panel.querySelector('textarea');
                if (ta) ta.focus();
            }
        });
    });

    document.querySelectorAll('[data-close-panel]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-close-panel');
            const panel = targetId ? document.getElementById(targetId) : null;
            if (panel) panel.hidden = true;
        });
    });

    /* 10. Settings Tabs (Profile / Security) */
    const tabButtons = document.querySelectorAll('[data-tab-target]');
    if (tabButtons.length > 0) {
        const activateTab = (targetId) => {
            tabButtons.forEach((btn) => {
                const isActive = btn.getAttribute('data-tab-target') === targetId;
                btn.classList.toggle('active', isActive);
                btn.setAttribute('aria-selected', String(isActive));
            });
            document.querySelectorAll('.tab-panel').forEach((panel) => {
                panel.hidden = panel.id !== targetId;
            });
        };

        tabButtons.forEach((btn) => {
            btn.addEventListener('click', () => activateTab(btn.getAttribute('data-tab-target')));
        });

        if (window.location.hash === '#security') activateTab('tabSecurity');
    }

    /* 11. Live image preview for avatar & cover image uploads */
    document.querySelectorAll('[data-image-preview]').forEach((input) => {
        input.addEventListener('change', () => {
            const wrapId = input.getAttribute('data-image-preview');
            const type = input.getAttribute('data-preview-type');
            const wrap = wrapId ? document.getElementById(wrapId) : null;
            const file = input.files && input.files[0];
            if (!wrap || !file || !file.type.startsWith('image/')) return;

            const reader = new FileReader();
            reader.onload = (e) => {
                const src = String(e.target?.result || '');
                wrap.hidden = false;
                wrap.innerHTML = '';
                const img = document.createElement('img');
                img.src = src;
                img.alt = 'Selected image preview';
                img.className = type === 'avatar' ? 'avatar avatar-img avatar-xl' : 'cover-preview-img';
                wrap.appendChild(img);
            };
            reader.readAsDataURL(file);
        });
    });

    /* 12. Live tag preview chips */
    const tagsInput = document.getElementById('postTags');
    const tagPreviewList = document.getElementById('tagPreviewList');
    const parseTags = (raw) => {
        const seen = new Set();
        const out = [];
        raw.split(',').forEach((part) => {
            const clean = part.trim().replace(/^#+/, '').replace(/\s+/g, ' ');
            const key = clean.toLowerCase();
            if (clean.length >= 2 && !seen.has(key) && out.length < 8) {
                seen.add(key);
                out.push(clean);
            }
        });
        return out;
    };

    if (tagsInput && tagPreviewList) {
        const renderTagPreview = () => {
            tagPreviewList.innerHTML = '';
            parseTags(tagsInput.value).forEach((tag) => {
                const span = document.createElement('span');
                span.className = 'tag-chip';
                span.textContent = `#${tag}`;
                tagPreviewList.appendChild(span);
            });
        };
        renderTagPreview();
        tagsInput.addEventListener('input', renderTagPreview);
    }

    /* 13. Rich Text Editor Toolbar, Active States, Paste Cleanup, Sync & Live Preview */
    const richEditor = document.getElementById('richEditor');
    const hiddenContent = document.getElementById('postContent');
    const postForm = document.getElementById('postEditorForm');
    const wordCountEl = document.getElementById('wordCount');
    const readTimeEl = document.getElementById('readTimeEstimate');

    if (richEditor && hiddenContent) {
        const toolbarBtns = document.querySelectorAll('.rich-toolbar .toolbar-btn');

        const syncEditor = () => {
            hiddenContent.value = richEditor.innerHTML;
            if (wordCountEl && readTimeEl) {
                const plain = (richEditor.innerText || richEditor.textContent || '').trim();
                const words = plain ? plain.split(/\s+/).length : 0;
                const mins = Math.max(1, Math.ceil(words / 200));
                wordCountEl.textContent = `${words} word${words === 1 ? '' : 's'}`;
                readTimeEl.textContent = words === 0 ? '0 min read' : `${mins} min read`;
            }
        };

        const updateToolbarStates = () => {
            const sel = window.getSelection();
            if (!sel || !sel.rangeCount || !richEditor.contains(sel.anchorNode)) {
                return;
            }
            const activeBlock = (document.queryCommandValue('formatBlock') || '').replace(/[<>]/g, '').toLowerCase();

            toolbarBtns.forEach((btn) => {
                const cmd = btn.getAttribute('data-cmd');
                const block = btn.getAttribute('data-block');
                let isActive = false;

                if (cmd && cmd !== 'removeFormat') {
                    try { isActive = document.queryCommandState(cmd); } catch (_) { isActive = false; }
                } else if (block) {
                    isActive = activeBlock === block.toLowerCase();
                }

                btn.classList.toggle('is-active', Boolean(isActive));
            });
        };

        toolbarBtns.forEach((btn) => {
            btn.addEventListener('mousedown', (event) => {
                event.preventDefault();
            });

            btn.addEventListener('click', () => {
                richEditor.focus();
                const cmd = btn.getAttribute('data-cmd');
                const block = btn.getAttribute('data-block');
                const action = btn.getAttribute('data-action');

                if (cmd) {
                    document.execCommand(cmd, false, null);
                } else if (block) {
                    document.execCommand('formatBlock', false, `<${block}>`);
                } else if (action === 'link') {
                    const url = window.prompt('Enter URL (starting with https://, http://, or mailto:):', 'https://');
                    if (url && /^(https?:\/\/|mailto:)/i.test(url.trim())) {
                        document.execCommand('createLink', false, url.trim());
                    } else if (url !== null) {
                        window.alert('Please enter a valid URL starting with https://, http://, or mailto:.');
                    }
                }
                syncEditor();
                updateToolbarStates();
            });
        });

        richEditor.addEventListener('paste', (event) => {
            event.preventDefault();
            const text = (event.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, text);
            syncEditor();
        });

        richEditor.addEventListener('input', syncEditor);
        richEditor.addEventListener('keyup', updateToolbarStates);
        richEditor.addEventListener('mouseup', updateToolbarStates);
        document.addEventListener('selectionchange', updateToolbarStates);
        syncEditor();

        if (postForm) postForm.addEventListener('submit', syncEditor);

        // Write / Preview mode switcher
        const modeTabs = document.querySelectorAll('[data-editor-mode]');
        const writePane = document.getElementById('editorWritePane');
        const previewPane = document.getElementById('editorPreviewPane');

        if (modeTabs.length && writePane && previewPane) {
            modeTabs.forEach((tab) => {
                tab.addEventListener('click', () => {
                    const mode = tab.getAttribute('data-editor-mode');
                    modeTabs.forEach((t) => {
                        const active = t === tab;
                        t.classList.toggle('active', active);
                        t.setAttribute('aria-selected', String(active));
                    });

                    if (mode === 'preview') {
                        syncEditor();
                        const titleInput = document.getElementById('postTitle');
                        const catSelect = document.getElementById('postCategory');
                        const coverPreviewImg = document.querySelector('#coverPreviewWrap img');

                        const pTitle = document.getElementById('previewTitle');
                        const pMeta = document.getElementById('previewMeta');
                        const pCover = document.getElementById('previewCover');
                        const pBody = document.getElementById('previewBody');
                        const pTags = document.getElementById('previewTags');

                        if (pTitle) pTitle.textContent = (titleInput?.value.trim()) || 'Untitled post';

                        if (pMeta) {
                            pMeta.innerHTML = '';
                            if (catSelect && catSelect.value) {
                                const catPill = document.createElement('span');
                                catPill.className = 'category-pill';
                                catPill.textContent = catSelect.options[catSelect.selectedIndex].text;
                                pMeta.appendChild(catPill);
                            }
                            if (readTimeEl) {
                                const timePill = document.createElement('span');
                                timePill.className = 'meta-pill';
                                timePill.textContent = readTimeEl.textContent;
                                pMeta.appendChild(timePill);
                            }
                        }

                        if (pCover) {
                            pCover.innerHTML = '';
                            if (coverPreviewImg && coverPreviewImg.src) {
                                const img = document.createElement('img');
                                img.src = coverPreviewImg.src;
                                img.alt = 'Cover preview';
                                pCover.appendChild(img);
                            }
                        }

                        if (pBody) {
                            const temp = document.createElement('div');
                            temp.innerHTML = richEditor.innerHTML;
                            temp.querySelectorAll('script, style, iframe, object, embed').forEach((el) => el.remove());
                            temp.querySelectorAll('*').forEach((el) => {
                                [...el.attributes].forEach((attr) => {
                                    if (attr.name.toLowerCase().startsWith('on')) el.removeAttribute(attr.name);
                                    if (attr.name.toLowerCase() === 'href' && !/^(https?:\/\/|mailto:)/i.test(attr.value.trim())) {
                                        el.removeAttribute(attr.name);
                                    }
                                });
                            });
                            pBody.innerHTML = temp.innerHTML || '<p style="color:#A7A9AD;">Nothing written yet.</p>';
                        }

                        if (pTags && tagsInput) {
                            pTags.innerHTML = '';
                            parseTags(tagsInput.value).forEach((tag) => {
                                const chip = document.createElement('span');
                                chip.className = 'tag-chip';
                                chip.textContent = `#${tag}`;
                                pTags.appendChild(chip);
                            });
                        }

                        writePane.hidden = true;
                        previewPane.hidden = false;
                    } else {
                        previewPane.hidden = true;
                        writePane.hidden = false;
                    }
                });
            });
        }
    }

    /* 14. Gentle Scroll Reveal Animation */
    const revealTargets = document.querySelectorAll('.post-card, .category-card, .trending-card, .stat-card');
    if (revealTargets.length > 0 && !prefersReducedMotion && 'IntersectionObserver' in window) {
        revealTargets.forEach((el, idx) => {
            el.classList.add('reveal');
            el.style.transitionDelay = `${Math.min((idx % 6) * 40, 180)}ms`;
        });

        const observer = new IntersectionObserver(
            (entries, obs) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        obs.unobserve(entry.target);
                    }
                });
            },
            { threshold: 0.08, rootMargin: '0px 0px -24px 0px' }
        );

        revealTargets.forEach((el) => observer.observe(el));

        setTimeout(() => {
            revealTargets.forEach((el) => {
                const r = el.getBoundingClientRect();
                if (r.top < window.innerHeight + 80) el.classList.add('is-visible');
            });
        }, 350);
    }
});

/* ==========================================================================
   BlueInk Blog — Ultimate Upgrade Client-Side Behaviors
   (AJAX Likes/Bookmarks/Follows, Copy Link, Reading Progress, Autosave)
   ========================================================================== */

document.addEventListener('DOMContentLoaded', () => {
    const postEngage = async (form) => {
        const data = new FormData(form);
        data.set('response_mode', 'json');
        const res = await fetch(form.getAttribute('action') || 'engage_action.php', {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: data,
        });
        return res.json();
    };

    /* 15. AJAX Like Toggle */
    document.querySelectorAll('form[data-ajax-like]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const btn = form.querySelector('button');
            const label = form.querySelector('.like-count-label');
            const svg = form.querySelector('svg');
            if (btn) btn.disabled = true;
            try {
                const payload = await postEngage(form);
                if (payload.ok) {
                    if (label) label.textContent = String(payload.count);
                    if (btn) {
                        btn.classList.toggle('is-active', Boolean(payload.liked));
                        btn.setAttribute('aria-pressed', String(Boolean(payload.liked)));
                    }
                    if (svg) svg.setAttribute('fill', payload.liked ? 'currentColor' : 'none');
                }
            } catch (_) {
                form.submit();
            } finally {
                if (btn) btn.disabled = false;
            }
        });
    });

    /* 16. AJAX Bookmark Toggle */
    document.querySelectorAll('form[data-ajax-bookmark]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const btn = form.querySelector('button');
            const label = form.querySelector('.bm-label');
            const svg = form.querySelector('svg');
            if (btn) btn.disabled = true;
            try {
                const payload = await postEngage(form);
                if (payload.ok) {
                    if (label) label.textContent = payload.bookmarked ? 'Saved' : 'Save';
                    if (btn) {
                        btn.classList.toggle('is-active', Boolean(payload.bookmarked));
                        btn.setAttribute('aria-pressed', String(Boolean(payload.bookmarked)));
                    }
                    if (svg) svg.setAttribute('fill', payload.bookmarked ? 'currentColor' : 'none');
                }
            } catch (_) {
                form.submit();
            } finally {
                if (btn) btn.disabled = false;
            }
        });
    });

    /* 17. AJAX Follow Author Toggle */
    document.querySelectorAll('form[data-ajax-follow]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const btn = form.querySelector('button');
            const countEl = document.getElementById('authorFollowerCount');
            if (btn) btn.disabled = true;
            try {
                const payload = await postEngage(form);
                if (payload.ok) {
                    if (btn) {
                        btn.textContent = payload.following ? 'Following' : '+ Follow Author';
                        btn.classList.toggle('btn-primary', !payload.following);
                        btn.classList.toggle('btn-outline', Boolean(payload.following));
                    }
                    if (countEl && typeof payload.followers === 'number') {
                        countEl.textContent = `${payload.followers} ${payload.followers === 1 ? 'follower' : 'followers'}`;
                    }
                }
            } catch (_) {
                form.submit();
            } finally {
                if (btn) btn.disabled = false;
            }
        });
    });

    /* 18. Copy Canonical Share Link */
    document.querySelectorAll('[data-copy-link]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = btn.getAttribute('data-copy-link') || window.location.href;
            const span = btn.querySelector('span');
            const orig = span ? span.textContent : 'Copy Link';
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(url);
                } else {
                    const temp = document.createElement('input');
                    temp.value = url;
                    document.body.appendChild(temp);
                    temp.select();
                    document.execCommand('copy');
                    temp.remove();
                }
                if (span) span.textContent = 'Copied!';
                setTimeout(() => { if (span) span.textContent = orig; }, 2200);
            } catch (_) {
                window.prompt('Copy this link:', url);
            }
        });
    });

    /* 19. Reading Progress Bar & Throttled Server Sync */
    const progressFill = document.getElementById('readingProgressFill');
    const articleRoot = document.getElementById('articleRoot');
    if (progressFill && articleRoot) {
        const shouldTrack = articleRoot.getAttribute('data-track-progress') === 'true';
        const postId = articleRoot.getAttribute('data-post-id');
        const csrf = document.body.getAttribute('data-csrf') || '';
        let maxSent = 0;
        let syncTimer = null;

        const updateProgress = () => {
            const docHeight = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
            const pct = Math.max(0, Math.min(100, Math.round((window.scrollY / docHeight) * 100)));
            progressFill.style.width = `${pct}%`;

            if (shouldTrack && postId && csrf && pct >= maxSent + 15) {
                clearTimeout(syncTimer);
                syncTimer = setTimeout(() => {
                    maxSent = pct;
                    const fd = new FormData();
                    fd.append('csrf_token', csrf);
                    fd.append('action', 'reading_progress');
                    fd.append('post_id', postId);
                    fd.append('progress', String(pct));
                    fetch('engage_action.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' } }).catch(() => {});
                }, 900);
            }
        };

        updateProgress();
        window.addEventListener('scroll', updateProgress, { passive: true });
    }

    /* 20. Draft Autosave (every 15 seconds when content changes) */
    const editorForm = document.getElementById('postEditorForm');
    const autosaveStatus = document.getElementById('autosaveStatus');
    if (editorForm && editorForm.getAttribute('data-autosave') === 'true' && autosaveStatus) {
        const titleEl = document.getElementById('postTitle');
        const excerptEl = document.getElementById('postExcerpt');
        const richEl = document.getElementById('richEditor');
        const postIdInput = document.getElementById('autosavePostId');
        const clientTsInput = document.getElementById('clientUpdatedAt');
        const csrfInput = editorForm.querySelector('input[name="csrf_token"]');
        let dirty = false;
        let saving = false;

        const markDirty = () => {
            dirty = true;
            if (!saving) {
                autosaveStatus.textContent = 'Unsaved changes';
                autosaveStatus.className = 'autosave-status';
            }
        };

        if (titleEl) titleEl.addEventListener('input', markDirty);
        if (excerptEl) excerptEl.addEventListener('input', markDirty);
        if (richEl) richEl.addEventListener('input', markDirty);

        editorForm.addEventListener('submit', () => { dirty = false; });

        window.addEventListener('beforeunload', (e) => {
            if (dirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        const runAutosave = async () => {
            if (!dirty || saving || !richEl || !csrfInput) return;
            const titleVal = (titleEl?.value || '').trim();
            const plainVal = (richEl.innerText || richEl.textContent || '').trim();
            if (titleVal.length < 3 && plainVal.length < 5) return;

            saving = true;
            autosaveStatus.textContent = 'Saving draft...';
            autosaveStatus.className = 'autosave-status is-saving';

            try {
                const fd = new FormData();
                fd.append('csrf_token', csrfInput.value);
                fd.append('post_id', postIdInput?.value || '');
                fd.append('title', titleVal);
                fd.append('content', richEl.innerHTML);
                fd.append('excerpt', excerptEl?.value || '');
                fd.append('client_updated_at', clientTsInput?.value || '');

                const res = await fetch('autosave_post.php', {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: fd,
                });
                const payload = await res.json();

                if (payload.ok && !payload.skipped) {
                    if (postIdInput && payload.post_id) postIdInput.value = String(payload.post_id);
                    if (clientTsInput && payload.updated_at) clientTsInput.value = String(payload.updated_at);
                    dirty = false;
                    autosaveStatus.textContent = `Saved ${payload.saved_at}`;
                    autosaveStatus.className = 'autosave-status is-saved';
                } else if (payload.stale) {
                    autosaveStatus.textContent = 'Newer version exists — refresh!';
                    autosaveStatus.className = 'autosave-status is-error';
                } else if (payload.skipped) {
                    autosaveStatus.textContent = payload.message || 'Autosave skipped';
                    autosaveStatus.className = 'autosave-status';
                } else {
                    autosaveStatus.textContent = payload.error || 'Autosave failed';
                    autosaveStatus.className = 'autosave-status is-error';
                }
            } catch (_) {
                autosaveStatus.textContent = 'Autosave offline';
                autosaveStatus.className = 'autosave-status is-error';
            } finally {
                saving = false;
            }
        };

        setInterval(runAutosave, 15000);
    }
});
