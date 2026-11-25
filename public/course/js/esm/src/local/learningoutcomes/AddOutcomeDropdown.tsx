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
 * The add dropdown shown above the course learning outcomes.
 *
 * The page renders it for anyone who may manage learning outcomes, whether or not editing is on.
 *
 * @module     core_course/local/learningoutcomes/AddOutcomeDropdown
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useRef, useState} from 'react';
import {Button, Dropdown, DropdownItemAction} from '@moodlehq/design-system';
import {requireAsync} from '@moodle/lms/core/amd';
import Pending from '@moodle/lms/core/pending';

export type AddOutcomeItem = {
    /** Which modal the item opens. */
    action: string;
    label: string;
    description: string;
    /** The classes the item icon carries. */
    icon: string;
    /** The page that performs the same job without JavaScript. */
    url: string;
};

export type AddOutcomeDropdownProps = {
    courseid: number;
    /** The trigger label. */
    label: string;
    items: AddOutcomeItem[];
};

type LearningOutcomesModule = {
    openAddModal: (action: string, courseid: number, returnFocusTo?: HTMLElement | null) => Promise<void>;
};

/**
 * Render the add learning outcome dropdown.
 *
 * @param props Component props.
 * @returns The rendered dropdown.
 */
export default function AddOutcomeDropdown({courseid, label, items}: AddOutcomeDropdownProps) {
    const [open, setOpen] = useState(false);
    const dropdownReference = useRef<HTMLDivElement>(null);

    // A trigger ref would replace the ref Dropdown needs to position the menu. Dropdown clones the
    // trigger with that ref and then spreads the trigger's own props back over the clone, and under
    // React 19 a ref is one of those props, so it wins and the menu is left at the page origin.
    const getTrigger = () => dropdownReference.current?.querySelector<HTMLButtonElement>('.learningoutcomes-add-trigger');

    const selectItem = (item: AddOutcomeItem) => {
        const trigger = getTrigger() ?? null;
        setOpen(false);

        const pending = new Pending(`core_course/AddOutcomeDropdown:${item.action}`);
        requireAsync<LearningOutcomesModule>('core_course/learningoutcomes')
            .then(async learningOutcomes => learningOutcomes.openAddModal(item.action, courseid, trigger))
            .catch(() => {
                // If the page JS cannot load, fall back to the equivalent server-rendered page.
                globalThis.location.assign(item.url);
            })
            .finally(() => {
                pending.resolve();
            });
    };

    // DropdownTrigger does not support the primary button variant. Its emphasis, default and subtle
    // appearances map to secondary, outline-secondary and ghost variants. The design requires a
    // primary button, so pass a Button directly as the trigger, using the documented escape hatch.
    // Dropdown clones it with the positioning ref, ARIA attributes and interaction handlers.
    const trigger = (
        <Button
            className={[
                'learningoutcomes-add-trigger',
                'mds-dropdown-trigger',
                open ? 'mds-dropdown-trigger--open' : null,
            ].filter(Boolean).join(' ')}
            label={label}
            variant='primary'
            size='md'
            startIcon={<i className='fa-solid fa-plus' aria-hidden='true' />}
            endIcon={<i className='mds-dropdown-trigger__chevron' aria-hidden='true' />}
        />
    );

    return (
        <Dropdown ref={dropdownReference} trigger={trigger} open={open} onOpenChange={setOpen} placement='bottom-end'>
            {items.map(item => (
                <DropdownItemAction
                    key={item.action}
                    label={item.label}
                    description={item.description}
                    startIcon={<i className={item.icon} aria-hidden='true' />}
                    // Do not add data-action here. The page listens for clicks on that attribute in the server-rendered
                    // menu this component replaces. Adding it here would open the modal twice: once through that
                    // listener and once through onClick below.
                    onClick={() => {
                        selectItem(item);
                    }}
                />
            ))}
        </Dropdown>
    );
}
