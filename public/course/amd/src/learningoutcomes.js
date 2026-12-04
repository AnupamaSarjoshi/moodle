// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * JS module for the course learning outcomes page.
 *
 * @module    core_course/learningoutcomes
 * @copyright 2026 David Woloszyn <david.woloszyn@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Collapse from 'core_courseformat/local/collapse';
import ModalForm from 'core_form/modalform';
import ModalAlert from 'core/local/modal/alert';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalDeleteCancel from 'core/modal_delete_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {add as addToast, addToastRegion} from 'core/toast';
import {call as fetchMany} from 'core/ajax';
import {getString} from 'core/str';

/** The add menu action that creates a learning outcome owned by the course. */
const ACTION_ADD_COURSE_OUTCOME = 'addcourseoutcome';

/** The add menu action that links site-wide learning outcomes to the course. */
const ACTION_ADD_SITEWIDE_OUTCOMES = 'addsitewideoutcomes';

const selectors = {
    actionBar: '[data-region="learningoutcomes-action-bar"]',
    // The add control is a button once the React dropdown has mounted, and core/action_menu's
    // anchor until then, so both shapes are matched. Import and export are plain links.
    addTrigger: '[data-region="learningoutcomes-action-bar"] button, '
        + '[data-region="learningoutcomes-action-bar"] [role="button"]',
    outcomeList: '[data-for="course_sectionlist"]',
    outcome: '[data-outcomeid]',
    addItem: `[data-action="${ACTION_ADD_COURSE_OUTCOME}"], [data-action="${ACTION_ADD_SITEWIDE_OUTCOMES}"]`,
    editOutcome: '[data-action="editoutcome"]',
    removeOutcome: '[data-action="removeoutcome"]',
    refreshScales: '[data-action="refresh-scales"]',
    toastRegion: '.toast-wrapper',
    searchOutcomes: '[data-action="search-outcomes"]',
    selectAllOutcomes: '[data-action="select-all-outcomes"]',
    clearAllOutcomes: '[data-action="clear-all-outcomes"]',
    outcomeOption: '[data-region="outcome-option"]',
    outcomeRow: '[data-region="outcome-row"]',
    noOutcomes: '[data-region="no-sitewide-outcomes"]',
    modalSave: '[data-action="save"]',
    scaleSelect: 'select[name="scaleid"]',
    modalClose: '[data-action="hide"]',
};

/**
 * Initialise the course learning outcomes page.
 *
 * @param {Number} courseid The course the learning outcomes belong to.
 */
export const init = (courseid) => {
    const list = document.querySelector(selectors.outcomeList);
    if (list) {
        Collapse.init(list, {
            toggleAllSelector: '#collapsesections',
            collapseSelector: '[id^="coursecontentcollapseid"]',
        });
    }

    document.addEventListener('click', (event) => {
        const addItem = event.target.closest(selectors.addItem);
        if (addItem) {
            event.preventDefault();
            openAddModal(addItem.dataset.action, courseid, addItem);
            return;
        }

        const edit = event.target.closest(selectors.editOutcome);
        if (edit) {
            event.preventDefault();
            openCourseOutcomeModal(courseid, Number(edit.dataset.outcomeid), edit);
            return;
        }

        const remove = event.target.closest(selectors.removeOutcome);
        if (remove) {
            event.preventDefault();
            confirmRemoveOutcome(courseid, {
                outcomeid: Number(remove.dataset.outcomeid),
                outcomename: remove.dataset.outcomename,
                sitewide: remove.dataset.sitewide === '1',
                blocked: remove.dataset.blocked === '1',
                activitycount: Number(remove.dataset.activitycount ?? 0),
            }, remove);
        }
    });
};

/**
 * Open one of the add learning outcome modals.
 *
 * Called by the add dropdown, which may be the React component or the server-rendered fallback.
 *
 * @param {String} action Which modal to open.
 * @param {Number} courseid The course the learning outcomes belong to.
 * @param {HTMLElement} [returnFocusTo] The element focus goes back to when the modal closes.
 * @returns {Promise}
 */
export const openAddModal = async(action, courseid, returnFocusTo = null) => {
    if (action === ACTION_ADD_SITEWIDE_OUTCOMES) {
        return openSitewideOutcomesModal(courseid, returnFocusTo);
    }
    return openCourseOutcomeModal(courseid, 0, returnFocusTo);
};

/**
 * Open the modal that creates or edits a learning outcome owned by the course.
 *
 * @param {Number} courseid The course the learning outcome belongs to.
 * @param {Number} outcomeid The learning outcome being edited, or 0 to create one.
 * @param {HTMLElement} [returnFocusTo] The element focus goes back to when the modal closes.
 * @returns {Promise}
 */
const openCourseOutcomeModal = async(courseid, outcomeid, returnFocusTo = null) => {
    const titlekey = outcomeid ? 'editcourselearningoutcome_title' : 'addcourselearningoutcome_title';
    const modalForm = new ModalForm({
        formClass: 'core_course\\form\\course_learning_outcome',
        args: {courseid, outcomeid},
        modalConfig: {title: getString(titlekey, 'course'), large: false},
        saveButtonText: getString('save', 'core'),
        returnFocus: returnFocusTo,
    });

    watchForDiscardedChanges(modalForm);

    onBodyRendered(modalForm, () => {
        registerScaleRefresh(modalForm, courseid);
    });

    // Reload the page so the saved outcome appears in the list, along with any activities mapped to it.
    // The form queues the confirmation message to be displayed after the reload.
    modalForm.addEventListener(modalForm.events.FORM_SUBMITTED, () => {
        globalThis.location.reload();
    });

    return modalForm.show();
};

/**
 * Open the modal that chooses which site-wide learning outcomes the course uses.
 *
 * @param {Number} courseid The course the learning outcomes are linked to.
 * @param {HTMLElement} [returnFocusTo] The element focus goes back to when the modal closes.
 * @returns {Promise}
 */
const openSitewideOutcomesModal = async(courseid, returnFocusTo = null) => {
    const actionBar = document.querySelector(selectors.actionBar);

    // Only site administrators can create site-wide outcomes, so explain why none are available.
    // The site having none at all and the course already using them all read differently, so each
    // has its own wording, but either way there is nothing to choose from.
    let nothingToAdd = null;
    if (actionBar?.dataset.hassitewideoutcomes === '0') {
        nothingToAdd = 'nositewidelearningoutcomes';
    } else if (actionBar?.dataset.hasaddablesitewideoutcomes === '0') {
        nothingToAdd = 'allsitewidelearningoutcomesadded';
    }

    if (nothingToAdd) {
        const [title, body] = await Promise.all([
            getString(`${nothingToAdd}_title`, 'course'),
            getString(`${nothingToAdd}_info`, 'course'),
        ]);

        return ModalAlert.create({
            title,
            body,
            // The title is a sentence rather than a label, so the header lets it wrap.
            templateContext: {headerclasses: 'learningoutcomes-notice'},
            returnElement: returnFocusTo,
            removeOnClose: true,
            show: true,
        });
    }

    const modalForm = new ModalForm({
        formClass: 'core_course\\form\\sitewide_learning_outcomes',
        args: {courseid},
        modalConfig: {title: getString('addsitewidelearningoutcome_title', 'course'), large: false},
        saveButtonText: getString('save', 'core'),
        returnFocus: returnFocusTo,
    });

    onBodyRendered(modalForm, () => {
        registerOutcomePicker(modalForm);
    });

    // Reload the page so the newly linked outcomes appear in the list. The form queues the
    // confirmation message to be displayed after the reload.
    modalForm.addEventListener(modalForm.events.FORM_SUBMITTED, () => {
        globalThis.location.reload();
    });

    return modalForm.show();
};

/**
 * Open the edit modal for one learning outcome.
 *
 * Called by the action menu on a learning outcome, which may be the React component or the
 * server-rendered fallback.
 *
 * @param {Number} courseid The course the learning outcome belongs to.
 * @param {Number} outcomeid The learning outcome being edited.
 * @param {HTMLElement} [returnFocusTo] The element focus goes back to when the modal closes.
 * @returns {Promise}
 */
export const openEditModal = async(courseid, outcomeid, returnFocusTo = null) =>
    openCourseOutcomeModal(courseid, outcomeid, returnFocusTo);

/**
 * Tell the teacher that a learning outcome cannot be removed from the course.
 *
 * Its scale is used to grade activities, so removing it would also remove their grades.
 *
 * @param {String} outcomename The learning outcome name.
 * @param {Boolean} sitewide Whether it is site-wide, which only changes the wording.
 * @param {HTMLElement} [returnFocusTo] The element focus goes back to when the dialogue closes.
 * @returns {Promise}
 */
const explainOutcomeIsInUse = async(outcomename, sitewide, returnFocusTo = null) => {
    const [title, body] = await Promise.all([
        getString(sitewide ? 'cannotremovelearningoutcome_title' : 'cannotdeletelearningoutcome_title', 'course'),
        getString(sitewide ? 'cannotremovelearningoutcome_info' : 'cannotdeletelearningoutcome_info', 'course', outcomename),
    ]);

    // There is nothing to confirm, so the dialogue only needs to be acknowledged.
    return ModalAlert.create({
        title,
        body,
        returnElement: returnFocusTo,
        removeOnClose: true,
        show: true,
    });
};

/**
 * Build the body of the removal confirmation.
 *
 * @param {String} outcomename The learning outcome name.
 * @param {Boolean} sitewide Whether it is site-wide, and so only unlinked from the course.
 * @param {Number} activitycount How many activities it is linked to.
 * @returns {Promise<String>}
 */
const removalBody = (outcomename, sitewide, activitycount) => {
    if (!activitycount) {
        return getString(
            sitewide ? 'removesitewidelearningoutcome_info' : 'removecourselearningoutcome_info',
            'course',
            outcomename,
        );
    }

    const params = {name: outcomename, count: activitycount};

    if (activitycount === 1) {
        return getString(
            sitewide ? 'removesitewidelearningoutcome_info_activity' : 'removecourselearningoutcome_info_activity',
            'course',
            params,
        );
    }

    return getString(
        sitewide ? 'removesitewidelearningoutcome_info_activities' : 'removecourselearningoutcome_info_activities',
        'course',
        params,
    );
};

/**
 * Ask the teacher to confirm before removing a learning outcome from the course.
 *
 * A course-owned outcome is deleted, whereas a site-wide one is only unlinked. Called by the
 * action menu on a learning outcome, which may be the React component or the server-rendered
 * fallback.
 *
 * @param {Number} courseid The course the learning outcome is removed from.
 * @param {Object} outcome The learning outcome being removed.
 * @param {Number} outcome.outcomeid The learning outcome id.
 * @param {String} outcome.outcomename The learning outcome name, shown in the confirmation.
 * @param {Boolean} outcome.sitewide Whether it is site-wide, and so only unlinked.
 * @param {Boolean} [outcome.blocked] Whether its scale grades activities, so it cannot be taken out.
 * @param {Number} [outcome.activitycount] How many activities it is linked to.
 * @param {HTMLElement} [returnFocusTo] The element focus goes back to when the dialogue closes.
 * @returns {Promise}
 */
export const confirmRemoveOutcome = async(
    courseid,
    {outcomeid, outcomename, sitewide, blocked = false, activitycount = 0},
    returnFocusTo = null,
) => {
    // A learning outcome whose scale grades activities cannot be removed, so explain why instead.
    if (blocked) {
        await explainOutcomeIsInUse(outcomename, sitewide, returnFocusTo);
        return;
    }

    const [title, body, confirmlabel] = await Promise.all([
        getString(sitewide ? 'removesitewidelearningoutcome_title' : 'removecourselearningoutcome_title', 'course'),
        removalBody(outcomename, sitewide, activitycount),
        getString(sitewide ? 'remove' : 'delete', 'core'),
    ]);

    const modal = await ModalDeleteCancel.create({
        title,
        body,
        // A site-wide learning outcome is only unlinked, so the button does not say "Delete".
        buttons: {'delete': confirmlabel},
        returnElement: returnFocusTo,
        show: true,
    });

    // The removal waits for this dialogue to finish closing. The dialogue restores focus to the menu
    // it came from, and that menu is inside the learning outcome the removal takes out of the page,
    // so starting any earlier would leave focus on an element that is about to disappear.
    let removing = false;
    modal.getRoot().on(ModalEvents.delete, () => {
        removing = true;
    });

    modal.getRoot().on(ModalEvents.hidden, () => {
        if (removing) {
            removeOutcome(courseid, outcomeid);
        }
    });
};

/**
 * Remove a learning outcome from the course and update the page accordingly.
 *
 * @param {Number} courseid The course the learning outcome is removed from.
 * @param {Number} outcomeid The learning outcome being removed.
 * @returns {Promise}
 */
const removeOutcome = async(courseid, outcomeid) => {
    const pending = new Pending('core_course/learningoutcomes:remove');
    try {
        const result = await fetchMany([{
            methodname: 'core_course_remove_learning_outcome',
            args: {courseid, outcomeid},
        }])[0];

        document.querySelector(`[data-outcomeid="${outcomeid}"]`)?.remove();

        // Move focus to the add control after the outcome's menu is removed.
        document.querySelector(selectors.addTrigger)?.focus();

        // A site-wide learning outcome is only unlinked, so the course can be given it again. The
        // action bar was rendered before the removal, so what it says about the site-wide learning
        // outcomes left to add is now out of date.
        if (!result.deleted) {
            const actionBar = document.querySelector(selectors.actionBar);
            if (actionBar) {
                actionBar.dataset.hasaddablesitewideoutcomes = '1';
            }
        }

        // Use the server response to determine whether the outcome was deleted or unlinked.
        addToast(await getString(result.deleted ? 'learningoutcomedeleted' : 'sitewidelearningoutcomeremoved', 'course'));

        // The last outcome has been removed, so reload the page to display the empty state.
        if (!document.querySelector(selectors.outcome)) {
            globalThis.location.reload();
        }
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Run a callback whenever a modal form's fields are rendered in the page.
 *
 * The form fields are rendered after LOADED and may be rendered again after a no-submit
 * button click or a server-side validation error, so bind handlers whenever the body is rendered.
 * @param {ModalForm} modalForm The modal form to watch.
 * @param {Function} callback What to run once the fields are in the page.
 */
const onBodyRendered = (modalForm, callback) => {
    modalForm.addEventListener(modalForm.events.LOADED, () => {
        modalForm.modal.getRoot().on(ModalEvents.bodyRendered, callback);
    });
};

/**
 * Confirm before closing a modal that has unsaved changes.
 *
 * The initial form state is captured once the form is loaded and compared with the current state
 * whenever the teacher backs out, whether with Cancel, the close button or the Escape key.
 *
 * @param {ModalForm} modalForm The modal form to watch.
 */
const watchForDiscardedChanges = (modalForm) => {
    let initialstate = null;
    let asking = false;

    // Only the state the teacher started from counts as unchanged.
    const captureInitialState = () => {
        const state = serialiseForm(modalForm);
        if (state !== null) {
            initialstate ??= state;
        }
    };

    const hasUnsavedChanges = () => initialstate !== null && serialiseForm(modalForm) !== initialstate;

    /**
     * Determine where focus should return after the confirmation dialogue closes.
     *
     * If focus is still within the modal, restore it to the currently focused element.
     * Otherwise, use the modal dialogue itself as the fallback, as the modal root is
     * just a container and cannot receive focus.
     *
     * @returns {HTMLElement} The element to focus.
     */
    const returnFocusTarget = () => {
        const active = document.activeElement;
        if (active instanceof HTMLElement && modalForm.modal.getRoot()[0].contains(active)) {
            return active;
        }
        return modalForm.modal.getModal()[0];
    };

    /**
     * Ask the teacher to confirm discarding changes, unless a confirmation is already open.
     *
     * The dialogue is created asynchronously, so this prevents multiple confirmations from opening
     * if the teacher clicks the close button twice or presses Escape repeatedly.
     *
     * @returns {Promise}
     */
    const askToDiscard = async() => {
        if (asking) {
            return;
        }

        asking = true;
        try {
            await confirmDiscardChanges(modalForm, returnFocusTarget());
        } finally {
            asking = false;
        }
    };

    // The body may already be rendered before this listener is attached, so also capture the
    // initial state when the form is loaded.
    modalForm.addEventListener(modalForm.events.LOADED, () => {
        captureInitialState();
        modalForm.modal.getRoot().on(ModalEvents.bodyRendered, captureInitialState);
        watchForDismissal(modalForm, hasUnsavedChanges, askToDiscard);
    });

    modalForm.addEventListener(modalForm.events.CANCEL_BUTTON_PRESSED, (event) => {
        if (!hasUnsavedChanges()) {
            return;
        }

        // Keep the modal open until the teacher confirms they want to discard their changes.
        event.preventDefault();
        askToDiscard();
    });
};

/**
 * Ask before the close button or Escape key dismisses the modal with unsaved changes.
 *
 * These interactions dismiss the modal directly through core/modal, without firing a preventable
 * event. They are therefore intercepted during the capture phase on the modal root.
 *
 * @param {ModalForm} modalForm The modal form to watch.
 * @param {Function} hasUnsavedChanges Whether the form holds changes the teacher has not saved.
 * @param {Function} askToDiscard Puts the question to the teacher.
 */
const watchForDismissal = (modalForm, hasUnsavedChanges, askToDiscard) => {
    const root = modalForm.modal.getRoot()[0];

    const intercept = (event) => {
        if (!hasUnsavedChanges()) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        askToDiscard();
    };

    // Ignore non-element targets, which do not support closest().
    const closeButton = ({target}) => target instanceof Element ? target.closest(selectors.modalClose) : null;

    root.addEventListener('click', (event) => {
        if (closeButton(event)) {
            intercept(event);
        }
    }, true);

    root.addEventListener('keydown', (event) => {
        // Enter and Space activate the button on keydown, so intercept them before core closes the modal.
        // Match core's modifier check; Escape is handled regardless of modifiers.
        const modified = event.shiftKey || event.metaKey || event.altKey || event.ctrlKey;
        const activatesclose = ['Enter', ' '].includes(event.key) && !modified && closeButton(event);
        if (event.key === 'Escape' || activatesclose) {
            intercept(event);
        }
    }, true);
};

/**
 * Ask the teacher to confirm whether they want to discard their unsaved changes.
 *
 * @param {ModalForm} modalForm The modal form that has unsaved changes.
 * @param {HTMLElement} returnfocusto The element to restore focus to.
 * @returns {Promise} Resolves once the teacher has answered.
 */
const confirmDiscardChanges = async(modalForm, returnfocusto) => {
    const [title, body, discard, keepediting] = await Promise.all([
        getString('discardlearningoutcome_title', 'course'),
        getString('discardlearningoutcome_info', 'course'),
        getString('discardlearningoutcome', 'course'),
        getString('keepeditinglearningoutcome', 'course'),
    ]);

    const modal = await ModalSaveCancel.create({
        title,
        body: Templates.render('core_course/learningoutcomes_discard_body', {body}),
        // The cancel button comes first, so carrying on editing is offered before discarding.
        buttons: {cancel: keepediting, save: discard},
        returnElement: returnfocusto,
        removeOnClose: true,
        show: true,
    });

    let discarding = false;
    modal.getRoot().on(ModalEvents.save, () => {
        discarding = true;
    });

    return new Promise((resolve) => {
        modal.getRoot().on(ModalEvents.hidden, () => {
            if (discarding) {
                // Wait until focus has been restored before closing the form.
                modalForm.modal.hide();
            }
            resolve();
        });
    });
};

/**
 * Serialise the fields of a modal form so two states can be compared.
 *
 * @param {ModalForm} modalForm The modal form to read.
 * @returns {?String} The serialised state, or null when the form is not in the page. An empty
 *                    string would read as a state the form had been in, and every later comparison
 *                    would then report changes the teacher never made.
 */
const serialiseForm = (modalForm) => {
    const form = modalForm.modal?.getRoot()[0].querySelector('form');
    if (!form) {
        return null;
    }
    return new URLSearchParams(new FormData(form)).toString();
};

/**
 * Let the teacher refresh the scale menu after creating a scale in another tab.
 *
 * @param {ModalForm} modalForm The course learning outcome modal.
 * @param {Number} courseid The course whose scales are listed.
 */
const registerScaleRefresh = (modalForm, courseid) => {
    const root = modalForm.modal.getRoot()[0];
    const button = root.querySelector(selectors.refreshScales);
    const select = root.querySelector(selectors.scaleSelect);
    if (!button || !select) {
        return;
    }

    // Toasts go to the page's last region, which the modal covers. Give the modal its own region
    // so confirmations remain visible. The body can be re-rendered, so add the region only once.
    if (!root.querySelector(selectors.toastRegion)) {
        addToastRegion(root);
    }

    button.addEventListener('click', async() => {
        const pending = new Pending('core_course/learningoutcomes:scales');
        button.disabled = true;
        try {
            const response = await fetchMany([{
                methodname: 'core_course_get_learning_outcome_scales',
                args: {courseid},
            }])[0];

            rebuildScaleMenu(select, response.groups);
            addToast(await getString('learningoutcomescalesrefreshed', 'course'));
        } catch (error) {
            Notification.exception(error);
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    });
};

/**
 * Rebuild the scale menu options, preserving the current selection when it is still available.
 *
 * @param {HTMLSelectElement} select The scale menu.
 * @param {Object[]} groups The scale groups returned by the web service.
 */
const rebuildScaleMenu = (select, groups) => {
    const previous = select.value;
    select.replaceChildren();

    groups.forEach((group) => {
        const parent = group.label === '' ? select : document.createElement('optgroup');
        if (parent !== select) {
            parent.label = group.label;
            select.append(parent);
        }
        group.options.forEach((option) => {
            const element = document.createElement('option');
            element.value = option.value;
            element.textContent = option.name;
            parent.append(element);
        });
    });

    select.value = previous;
    if (select.selectedIndex === -1) {
        select.selectedIndex = 0;
    }
};

/**
 * Set up search, bulk selection and the selected count for the site-wide learning outcome picker.
 *
 * @param {ModalForm} modalForm The site-wide learning outcomes modal.
 */
const registerOutcomePicker = (modalForm) => {
    const root = modalForm.modal.getRoot()[0];
    const options = Array.from(root.querySelectorAll(selectors.outcomeOption));
    if (!options.length) {
        // The picker only offers outcomes the course does not already use, so it can be empty
        // if all outcomes are already used or site-wide outcomes were removed since the page loaded.
        // Nothing can be saved in either case, so leave Cancel as the only option.
        if (root.querySelector(selectors.noOutcomes)) {
            modalForm.modal.getFooter()[0].querySelector(selectors.modalSave)?.remove();
        }
        return;
    }

    // The footer survives body re-renders, so the counter only needs to be added once.
    const footer = modalForm.modal.getFooter()[0];
    let counter = footer.querySelector('[data-region="outcome-count"]');
    if (!counter) {
        counter = document.createElement('span');
        counter.dataset.region = 'outcome-count';
        counter.classList.add('me-auto', 'text-muted');
        footer.prepend(counter);
    }

    const visibleOptions = () => options.filter((option) => !option.closest(selectors.outcomeRow).hidden);

    const refreshCounter = async() => {
        const count = options.filter((option) => option.checked).length;
        counter.textContent = await getString('learningoutcomesselectedcount', 'course', count);
    };

    const search = root.querySelector(selectors.searchOutcomes);
    search?.addEventListener('input', () => {
        const needle = search.value.trim().toLowerCase();
        options.forEach((option) => {
            const haystack = `${option.dataset.outcomename}`.toLowerCase();
            option.closest(selectors.outcomeRow).hidden = needle !== '' && !haystack.includes(needle);
        });
    });

    const selectall = root.querySelector(selectors.selectAllOutcomes);
    selectall?.addEventListener('change', () => {
        visibleOptions().forEach((option) => {
            option.checked = selectall.checked;
        });
        refreshCounter();
    });

    root.querySelector(selectors.clearAllOutcomes)?.addEventListener('click', () => {
        options.forEach((option) => {
            option.checked = false;
        });
        if (selectall) {
            selectall.checked = false;
        }
        refreshCounter();
    });

    // The form is replaced on each body render, so this listener is attached to the current form only.
    root.querySelector('form')?.addEventListener('change', (event) => {
        if (event.target.matches(selectors.outcomeOption)) {
            refreshCounter();
        }
    });

    refreshCounter();
};
