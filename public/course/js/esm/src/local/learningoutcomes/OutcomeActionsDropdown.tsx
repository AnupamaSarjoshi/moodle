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
 * The actions menu shown on every course learning outcome.
 *
 * The page renders it for anyone who may manage learning outcomes, whether or not editing is on.
 *
 * @module     core_course/local/learningoutcomes/OutcomeActionsDropdown
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useRef, useState} from 'react';
import {Dropdown, DropdownItemAction, DropdownTrigger} from '@moodlehq/design-system';
import {requireAsync} from '@moodle/lms/core/amd';
import Pending from '@moodle/lms/core/pending';

export type OutcomeActionItem = {
    /** Whether the item edits the learning outcome or removes it from the course. */
    action: 'editoutcome' | 'removeoutcome';
    label: string;
    /** The classes the item icon carries. */
    icon: string;
    /** The page that performs the same job without JavaScript. */
    url: string;
};

export type OutcomeActionsDropdownProps = {
    courseid: number;
    outcomeid: number;
    outcomename: string;
    /** Whether the learning outcome is site-wide, and so only unlinked rather than deleted. */
    sitewide: boolean;
    /** Whether its scale grades activities, so it cannot be taken out of the course. */
    blocked: boolean;
    /** How many activities the learning outcome is linked to. */
    activitycount: number;
    /** The accessible name of the trigger, which names the learning outcome. */
    label: string;
    items: OutcomeActionItem[];
};

type LearningOutcomesModule = {
    openEditModal: (courseid: number, outcomeid: number, returnFocusTo?: HTMLElement | null) => Promise<void>;
    confirmRemoveOutcome: (
        courseid: number,
        outcome: {
            outcomeid: number;
            outcomename: string;
            sitewide: boolean;
            blocked: boolean;
            activitycount: number;
        },
        returnFocusTo?: HTMLElement | null,
    ) => Promise<void>;
};

/**
 * Render the actions menu for one learning outcome.
 *
 * @param props Component props.
 * @returns The rendered dropdown.
 */
export default function OutcomeActionsDropdown(props: OutcomeActionsDropdownProps) {
    const {courseid, outcomeid, outcomename, sitewide, blocked, activitycount, label, items} = props;
    const [open, setOpen] = useState(false);
    const dropdownReference = useRef<HTMLDivElement>(null);

    // A trigger ref would replace the ref Dropdown needs to position the menu.
    const getTrigger = () =>
        dropdownReference.current?.querySelector<HTMLButtonElement>('.learningoutcomes-actions-trigger');

    const selectItem = (item: OutcomeActionItem) => {
        const trigger = getTrigger() ?? null;
        setOpen(false);

        const pending = new Pending(`core_course/OutcomeActionsDropdown:${item.action}:${outcomeid}`);
        requireAsync<LearningOutcomesModule>('core_course/learningoutcomes')
            .then(async learningOutcomes => {
                if (item.action === 'editoutcome') {
                    return learningOutcomes.openEditModal(courseid, outcomeid, trigger);
                }

                return learningOutcomes.confirmRemoveOutcome(
                    courseid,
                    {
                        outcomeid,
                        outcomename,
                        sitewide,
                        blocked,
                        activitycount,
                    },
                    trigger,
                );
            })
            .catch(() => {
                // If the page JS cannot load, fall back to the equivalent server-rendered page.
                globalThis.location.assign(item.url);
            })
            .finally(() => {
                pending.resolve();
            });
    };

    const trigger = (
        <DropdownTrigger
            className='learningoutcomes-actions-trigger'
            label={label}
            appearance='subtle'
            size='md'
            open={open}
            iconOnly
            startIcon={<i className='fa-solid fa-ellipsis-vertical' aria-hidden='true' />}
        />
    );

    return (
        <Dropdown ref={dropdownReference} trigger={trigger} open={open} onOpenChange={setOpen} placement='bottom-end'>
            <div role='none' className='learningoutcomes-actions-menu'>
                {items.map(item => (
                    <DropdownItemAction
                        key={item.action}
                        label={item.label}
                        // Removing a learning outcome cannot be undone, so it is styled as destructive.
                        variant={item.action === 'removeoutcome' ? 'danger' : 'default'}
                        startIcon={<i className={item.icon} aria-hidden='true' />}
                        onClick={() => {
                            selectItem(item);
                        }}
                    />
                ))}
            </div>
        </Dropdown>
    );
}
