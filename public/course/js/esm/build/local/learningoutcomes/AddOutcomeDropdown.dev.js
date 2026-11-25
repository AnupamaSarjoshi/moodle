var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * The add dropdown shown above the course learning outcomes.
 *
 * The page renders it for anyone who may manage learning outcomes, whether or not editing is on.
 *
 * @module     core_course/local/learningoutcomes/AddOutcomeDropdown
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useRef, useState } from "react";
import { Button, Dropdown, DropdownItemAction } from "@moodlehq/design-system";
import { requireAsync } from "@moodle/lms/core/amd";
import Pending from "@moodle/lms/core/pending";
function AddOutcomeDropdown({ courseid, label, items }) {
  const [open, setOpen] = useState(false);
  const dropdownReference = useRef(null);
  const getTrigger = /* @__PURE__ */ __name(() => dropdownReference.current?.querySelector(".learningoutcomes-add-trigger"), "getTrigger");
  const selectItem = /* @__PURE__ */ __name((item) => {
    const trigger2 = getTrigger() ?? null;
    setOpen(false);
    const pending = new Pending(`core_course/AddOutcomeDropdown:${item.action}`);
    requireAsync("core_course/learningoutcomes").then(async (learningOutcomes) => learningOutcomes.openAddModal(item.action, courseid, trigger2)).catch(() => {
      globalThis.location.assign(item.url);
    }).finally(() => {
      pending.resolve();
    });
  }, "selectItem");
  const trigger = /* @__PURE__ */ jsxDEV(
    Button,
    {
      className: [
        "learningoutcomes-add-trigger",
        "mds-dropdown-trigger",
        open ? "mds-dropdown-trigger--open" : null
      ].filter(Boolean).join(" "),
      label,
      variant: "primary",
      size: "md",
      startIcon: /* @__PURE__ */ jsxDEV("i", { className: "fa-solid fa-plus", "aria-hidden": "true" }, void 0, false, {
        fileName: "public/course/js/esm/src/local/learningoutcomes/AddOutcomeDropdown.tsx",
        lineNumber: 98,
        columnNumber: 24
      }, this),
      endIcon: /* @__PURE__ */ jsxDEV("i", { className: "mds-dropdown-trigger__chevron", "aria-hidden": "true" }, void 0, false, {
        fileName: "public/course/js/esm/src/local/learningoutcomes/AddOutcomeDropdown.tsx",
        lineNumber: 99,
        columnNumber: 22
      }, this)
    },
    void 0,
    false,
    {
      fileName: "public/course/js/esm/src/local/learningoutcomes/AddOutcomeDropdown.tsx",
      lineNumber: 89,
      columnNumber: 9
    },
    this
  );
  return /* @__PURE__ */ jsxDEV(Dropdown, { ref: dropdownReference, trigger, open, onOpenChange: setOpen, placement: "bottom-end", children: items.map((item) => /* @__PURE__ */ jsxDEV(
    DropdownItemAction,
    {
      label: item.label,
      description: item.description,
      startIcon: /* @__PURE__ */ jsxDEV("i", { className: item.icon, "aria-hidden": "true" }, void 0, false, {
        fileName: "public/course/js/esm/src/local/learningoutcomes/AddOutcomeDropdown.tsx",
        lineNumber: 110,
        columnNumber: 32
      }, this),
      onClick: () => {
        selectItem(item);
      }
    },
    item.action,
    false,
    {
      fileName: "public/course/js/esm/src/local/learningoutcomes/AddOutcomeDropdown.tsx",
      lineNumber: 106,
      columnNumber: 17
    },
    this
  )) }, void 0, false, {
    fileName: "public/course/js/esm/src/local/learningoutcomes/AddOutcomeDropdown.tsx",
    lineNumber: 104,
    columnNumber: 9
  }, this);
}
__name(AddOutcomeDropdown, "AddOutcomeDropdown");
export {
  AddOutcomeDropdown as default
};
//# sourceMappingURL=AddOutcomeDropdown.dev.js.map
