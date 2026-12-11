/**
 * Javascript for Ivy Meeting Rooms Booking
 * Version: 6.7.0 - Recurrence is now editable; regenerates future occurrences
 * Version: 6.8.0 - Edit and delete share one "scope" field (getEditScope);
 *                  delete shows how many bookings the server removed
 */

document.addEventListener('DOMContentLoaded', function() {
    const roomSelect = document.getElementById('mrb-room-selector');
    const bookingModal = document.getElementById('mrb-booking-modal');
    const editModal = document.getElementById('mrb-edit-modal');
    const closeButtons = document.querySelectorAll('.mrb-modal-close-button');
    const bookingForm = document.getElementById('mrb-booking-form');
    const editForm = document.getElementById('mrb-edit-form');
    const formMessage = document.getElementById('mrb-form-message');
    const editFormMessage = document.getElementById('mrb-edit-form-message');
    const deleteButton = document.getElementById('mrb-delete-button');

    // --- HELPER: Show Loading State ---
    function setButtonLoading(button, isLoading, loadingText = 'Processing...') {
        if (!button) return;
        if (isLoading) {
            button.dataset.originalText = button.textContent;
            button.textContent = loadingText;
            button.disabled = true;
            button.style.opacity = '0.6';
            button.style.cursor = 'not-allowed';
        } else {
            button.textContent = button.dataset.originalText || button.textContent;
            button.disabled = false;
            button.style.opacity = '1';
            button.style.cursor = 'pointer';
        }
    }

    // --- HELPER: Guests are mandatory unless the meeting is marked "Open" ---
    function mrbHasGuest(form) {
        const isOpen = form.querySelector('input[name="is_open"]');
        if (isOpen && isOpen.checked) return true;
        const checkedUser = form.querySelector('input[name="attendee_users[]"]:checked');
        const checkedRole = form.querySelector('input[name="attendee_roles[]"]:checked');
        return !!(checkedUser || checkedRole);
    }

    // --- HELPER: Show Message ---
    function showMessage(element, message, type = 'info') {
        if (!element) return;
        const colors = {
            success: '#28a745',
            error: '#dc3545',
            warning: '#ffc107',
            info: '#17a2b8'
        };
        element.innerHTML = `<div style="padding: 10px; margin: 10px 0; background: ${colors[type]}15; border-left: 3px solid ${colors[type]}; border-radius: 4px; color: ${colors[type]};">${message}</div>`;
    }

    // --- 1. ROOM SELECTOR NAVIGATION ---
    if (roomSelect) {
        roomSelect.addEventListener('change', function() {
            const selectedRoom = this.value;
            const url = new URL(window.location.href);
            url.searchParams.set('mrb_room', selectedRoom);
            if (!url.searchParams.has('mrb_view')) {
                url.searchParams.set('mrb_view', 'weekly');
            }
            window.location.href = url.toString();
        });
    }

    // --- 2. SEARCH FILTER LOGIC ---
    function handleAttendeeSearch(inputId, listId) {
        const searchInput = document.getElementById(inputId);
        const listContainer = document.getElementById(listId);
        if (!searchInput || !listContainer) return;
        searchInput.addEventListener('input', function() {
            const filter = searchInput.value.toLowerCase();
            const labels = listContainer.querySelectorAll('label');
            labels.forEach(label => {
                const text = label.textContent.toLowerCase();
                label.style.display = text.includes(filter) ? 'flex' : 'none';
            });
        });
    }
    handleAttendeeSearch('mrb-user-search', 'mrb-booking-user-list');
    handleAttendeeSearch('mrb-edit-user-search', 'mrb-edit-attendee-users');

    // --- 3. TIME FORMATTING HELPERS ---
    function formatTime(hour) {
        const h = Math.floor(hour);
        const m = String(Math.round((hour % 1) * 60)).padStart(2, "0");
        const ampm = h >= 12 ? 'pm' : 'am';
        const displayH = h % 12 || 12;
        return `${displayH}:${m} ${ampm}`;
    }

    window.populateEndTime = function(startTime, endTimeSelect, defaultSelection) {
        if (!endTimeSelect) return;
        const startVal = parseFloat(startTime);
        endTimeSelect.innerHTML = '';
        for (let i = startVal + 0.25; i <= 19; i += 0.25) {
            const option = document.createElement('option');
            option.value = i;
            option.textContent = formatTime(i);
            if (i === defaultSelection) { option.selected = true; }
            endTimeSelect.appendChild(option);
        }
    };

    // --- 4. RECURRENCE UI TOGGLE ---
    const recurrenceSelect = document.getElementById('mrb-recurrence');
    const recurrenceCountGroup = document.getElementById('mrb-recurrence-count-group');

    if (recurrenceSelect && recurrenceCountGroup) {
        recurrenceSelect.addEventListener('change', function() {
            if (this.value !== 'non-recurring') {
                recurrenceCountGroup.style.display = 'block';
            } else {
                recurrenceCountGroup.style.display = 'none';
            }
        });
    }

    // Same toggle for the edit modal's recurrence field
    const editRecurrenceSelect = document.getElementById('mrb-edit-recurrence');
    const editRecurrenceCountGroup = document.getElementById('mrb-edit-recurrence-count-group');

    if (editRecurrenceSelect && editRecurrenceCountGroup) {
        editRecurrenceSelect.addEventListener('change', function() {
            editRecurrenceCountGroup.style.display = (this.value !== 'non-recurring') ? 'block' : 'none';
        });
    }

    // --- 5. GLOBAL CLICK LOGIC (MODAL OPENING) ---
    const mrbContainer = document.querySelector('.mrb-calendar-container');
    if (mrbContainer) {
        mrbContainer.addEventListener('click', function(e) {
            const clickedSlot = e.target.closest('.mrb-day-slot');
            const clickedEvent = e.target.closest('[data-reservation-id]');
            const clickedAvailableRoom = e.target.closest('.mrb-room-available');
            const clickedAdminEdit = e.target.closest('.mrb-admin-edit');
            
            // A. Handle Existing Reservations
            if (clickedEvent || clickedAdminEdit) {
                const resData = clickedEvent ? clickedEvent.dataset : clickedAdminEdit.dataset;
                if (!resData) return;

                const fields = {
                    roomName: document.getElementById('mrb-edit-room-name'),
                    dispDate: document.getElementById('mrb-edit-display-date'),
                    resId: document.getElementById('mrb-edit-reservation-id'),
                    roomId: document.getElementById('mrb-edit-room-id'),
                    userDisp: document.getElementById('mrb-edit-user-name-display'),
                    notes: document.getElementById('mrb-edit-notes'),
                    dateInput: document.getElementById('mrb-edit-date-input'),
                    start: document.getElementById('mrb-edit-start-time'),
                    end: document.getElementById('mrb-edit-end-time'),
                    recur: document.getElementById('mrb-edit-recurrence')
                };

                if (fields.roomName) fields.roomName.textContent = resData.roomName || "Room";
                if (fields.dispDate) fields.dispDate.textContent = resData.date || "";
                if (fields.resId) fields.resId.value = resData.reservationId || "";
                if (fields.roomId) fields.roomId.value = resData.roomId || "";
                if (fields.userDisp) fields.userDisp.value = resData.userName || 'System';
                if (fields.notes) fields.notes.value = resData.meetingName || '';
                if (fields.dateInput) fields.dateInput.value = resData.date || "";
                if (fields.start) fields.start.value = resData.startTime || "";
                
                if (fields.end && resData.startTime && resData.endTime) {
                    populateEndTime(resData.startTime, fields.end, parseFloat(resData.endTime));
                }
                if (fields.recur) fields.recur.value = resData.recurrence || 'non-recurring';

                // Reset the "number of occurrences" field each time the modal opens —
                // it only applies to the newly regenerated occurrences, not the original series.
                const editRecurCountInput = document.getElementById('mrb-edit-recurrence-count');
                if (editRecurCountInput) editRecurCountInput.value = 10;
                if (editRecurrenceCountGroup) {
                    editRecurrenceCountGroup.style.display = (fields.recur && fields.recur.value !== 'non-recurring') ? 'block' : 'none';
                }

                // Track recurrence for delete button (avoids relying on disabled select)
                currentReservationRecurrence = resData.recurrence || 'non-recurring';

                // Show/hide scope container based on whether it's a recurring series
                const scopeContainer = document.getElementById('mrb-edit-scope-container');
                if (scopeContainer) {
                    const isSeries = (resData.recurrence && resData.recurrence !== 'non-recurring');
                    scopeContainer.style.display = isSeries ? 'block' : 'none';
                    // Default to "single" option
                    const singleCheck = scopeContainer.querySelector('input[value="single"]');
                    if (singleCheck) singleCheck.checked = true;
                }

                // ENHANCED: Show loading indicator while fetching attendees
                if (editFormMessage) {
                    editFormMessage.innerHTML = '<div style="color: #666; padding: 5px;">Loading reservation details...</div>';
                }

                fetch(mrb_ajax.ajax_url + '?action=mrb_get_reservation_attendees&reservation_id=' + resData.reservationId)
                    .then(response => response.json())
                    .then(result => {
                        if (editFormMessage) editFormMessage.innerHTML = '';
                        
                        if (result.success) {
                            const editAgenda = document.getElementById('mrb-edit-agenda');
                            const editOpen = document.getElementById('mrb-edit-is-open');
                            const editVirtual = document.getElementById('mrb-edit-virtual-room-id');

                            if(editAgenda) editAgenda.value = result.data.agenda || '';
                            if(editOpen) editOpen.checked = (result.data.is_open == 1);
                            if(editVirtual) editVirtual.value = result.data.virtual_room_id || '';

                            document.querySelectorAll('.mrb-edit-role-check, .mrb-edit-user-check').forEach(c => c.checked = false);
                            result.data.roles.forEach(slug => {
                                const ck = document.querySelector(`.mrb-edit-role-check[value="${slug}"]`);
                                if (ck) ck.checked = true;
                            });
                            result.data.users.forEach(id => {
                                const ck = document.querySelector(`.mrb-edit-user-check[value="${id}"]`);
                                if (ck) ck.checked = true;
                            });
                        } else {
                            showMessage(editFormMessage, 'Could not load complete details.', 'warning');
                        }
                    })
                    .catch(error => {
                        showMessage(editFormMessage, 'Error loading reservation details.', 'error');
                        console.error('Fetch error:', error);
                    });

                if (editModal) editModal.classList.add('open');
            }  
            // B. Handle Empty Slots (Booking Mode)
            else if (clickedSlot && !clickedSlot.classList.contains('mrb-closed-slot')) {
                const date = clickedSlot.dataset.date;
                let startTime = parseFloat(clickedSlot.dataset.startTime || clickedSlot.dataset.hour);
                
                if (!date || isNaN(startTime)) return;

                if (mrbContainer.querySelector('.mrb-weekly-grid')) {
                    const rect = clickedSlot.getBoundingClientRect();
                    // Snap the click to the 15-minute quarter of the hour that was clicked
                    const quarter = Math.min(3, Math.max(0, Math.floor(((e.clientY - rect.top) / rect.height) * 4)));
                    startTime += quarter * 0.25;
                }

                const roomId = clickedAvailableRoom ? clickedAvailableRoom.dataset.roomId : (roomSelect ? roomSelect.value : (clickedSlot.dataset.roomId || "0"));

                const fields = {
                    formRoomId: document.getElementById('mrb-form-room-id'),
                    dispRoomName: document.getElementById('mrb-display-room-name'),
                    formDate: document.getElementById('mrb-form-date'),
                    dispDate: document.getElementById('mrb-display-date'),
                    formStart: document.getElementById('mrb-form-start-time-select'),
                    formEnd: document.getElementById('mrb-form-end-time-select')
                };

                if (fields.formRoomId) fields.formRoomId.value = roomId;
                if (fields.dispRoomName) {
                    if (clickedAvailableRoom) {
                        fields.dispRoomName.textContent = clickedAvailableRoom.dataset.roomName;
                    } else if (roomSelect && roomSelect.options[roomSelect.selectedIndex]) {
                        fields.dispRoomName.textContent = roomSelect.options[roomSelect.selectedIndex].text;
                    } else {
                        fields.dispRoomName.textContent = "Room";
                    }
                }
                if (fields.formDate) fields.formDate.value = date;
                if (fields.dispDate) fields.dispDate.textContent = date;
                if (fields.formStart) fields.formStart.value = startTime;
                
                if (fields.formEnd) {
                    populateEndTime(startTime, fields.formEnd, startTime + 1.0);
                }
                
                if (recurrenceSelect) recurrenceSelect.value = 'non-recurring';
                if (recurrenceCountGroup) recurrenceCountGroup.style.display = 'none';

                // Clear any previous messages
                if (formMessage) formMessage.innerHTML = '';

                if (bookingModal) bookingModal.classList.add('open');
            }
        });
    }

    // --- 6. FORM SUBMISSIONS WITH LOADING STATES ---
    if (bookingForm) {
        bookingForm.addEventListener('submit', function(e) {
            e.preventDefault();

            if (!mrbHasGuest(bookingForm)) {
                showMessage(formMessage, 'Please add at least one guest, or mark this as an Open Meeting.', 'error');
                return;
            }

            const submitButton = bookingForm.querySelector('.mrb-submit-button');
            setButtonLoading(submitButton, true, 'Booking...');
            
            const formData = new FormData(bookingForm);
            formData.append('nonce', mrb_ajax.nonce);
            
            fetch(mrb_ajax.ajax_url, { method: 'POST', body: formData })
                .then(res => res.json())
                .then(result => {
                    if (result.success) {
                        showMessage(formMessage, result.data.message, 'success');
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        showMessage(formMessage, result.data.message, 'error');
                        setButtonLoading(submitButton, false);
                    }
                })
                .catch(error => {
                    showMessage(formMessage, 'Network error. Please try again.', 'error');
                    setButtonLoading(submitButton, false);
                    console.error('Booking error:', error);
                });
        });
    }

    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            e.preventDefault();

            if (!mrbHasGuest(editForm)) {
                showMessage(editFormMessage, 'Please add at least one guest, or mark this as an Open Meeting.', 'error');
                return;
            }

            const updateButton = editForm.querySelector('#mrb-update-button');
            setButtonLoading(updateButton, true, 'Updating...');
            
            const formData = new FormData(editForm);
            formData.append('nonce', mrb_ajax.nonce);
            // Same scope value delete uses — see getEditScope().
            formData.set('scope', getEditScope());

            fetch(mrb_ajax.ajax_url, { method: 'POST', body: formData })
                .then(res => res.json())
                .then(result => {
                    if (result.success) {
                        showMessage(editFormMessage, result.data.message, 'success');
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        showMessage(editFormMessage, result.data.message, 'error');
                        setButtonLoading(updateButton, false);
                    }
                })
                .catch(error => {
                    showMessage(editFormMessage, 'Network error. Please try again.', 'error');
                    setButtonLoading(updateButton, false);
                    console.error('Update error:', error);
                });
        });
    }

    // --- 7. DELETE ---
    // Scope ("single" / "series") is read in ONE place — getEditScope() — and
    // sent as "scope" for both update and delete. ajax.php reads it with
    // mrb_get_scope(). Don't add a second name for it.
    let currentReservationRecurrence = 'non-recurring'; // Track recurrence when modal opens

    function getEditScope() {
        if (!currentReservationRecurrence || currentReservationRecurrence === 'non-recurring') return 'single';
        const radio = editForm ? editForm.querySelector('input[name="scope"]:checked') : null;
        return (radio && radio.value === 'series') ? 'series' : 'single';
    }

    function processDelete(scope) {
        const resIdField = document.getElementById('mrb-edit-reservation-id');
        if (!resIdField || !resIdField.value) {
            alert('No reservation selected.');
            return;
        }
        const formData = new FormData();
        formData.append('action', 'mrb_delete_booking');
        formData.append('reservation_id', resIdField.value);
        formData.append('scope', scope);
        formData.append('nonce', mrb_ajax.nonce);

        setButtonLoading(deleteButton, true, 'Deleting...');

        fetch(mrb_ajax.ajax_url, { method: 'POST', body: formData })
            .then(res => res.json())
            .then(result => {
                if (result.success) {
                    // Server says how many it removed — a series delete that
                    // reports "Deleted 1 booking" means something's wrong.
                    showMessage(editFormMessage, result.data.message, 'success');
                    setTimeout(() => window.location.reload(), 1200);
                } else {
                    showMessage(editFormMessage, (result.data && result.data.message) || 'Error deleting reservation', 'error');
                    setButtonLoading(deleteButton, false);
                }
            })
            .catch(error => {
                showMessage(editFormMessage, 'Network error. Please try again.', 'error');
                setButtonLoading(deleteButton, false);
                console.error('Delete error:', error);
            });
    }

    if (deleteButton) {
        deleteButton.addEventListener('click', function(e) {
            const scope = getEditScope();
            const isSeries = currentReservationRecurrence && currentReservationRecurrence !== 'non-recurring';
            const question = !isSeries
                ? 'Are you sure you want to delete this reservation?'
                : (scope === 'series'
                    ? 'Delete all upcoming occurrences in this series? Past occurrences are kept.'
                    : 'Delete just this occurrence?');
            if (confirm(question)) {
                processDelete(scope);
            }
        });
    }

    // --- 8. MODAL CONTROLS (CLOSE) ---
    // Modals open/close by toggling .open on the .mrb-modal-overlay wrapper
    // (site-wide convention — main-logic.js holds off auto-refresh while one is open).
    function closeModals() {
        if (bookingModal) bookingModal.classList.remove('open');
        if (editModal) editModal.classList.remove('open');
    }
    closeButtons.forEach(btn => btn.addEventListener('click', closeModals));

    // Close on ESC key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeModals();
    });

    // Close on outside click
    [bookingModal, editModal].forEach(modal => {
        if (modal) {
            modal.addEventListener('click', function(e) {
                if (e.target === modal) modal.classList.remove('open');
            });
        }
    });
});