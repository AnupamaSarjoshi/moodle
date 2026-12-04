var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * The actions menu shown on every course learning outcome.
 *
 * The page renders it for anyone who may manage learning outcomes, whether or not editing is on.
 *
 * @module     core_course/local/learningoutcomes/OutcomeActionsDropdown
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useRef, useState } from "react";
import { Dropdown, DropdownItemAction, DropdownTrigger } from "@moodlehq/design-system";
import { requireAsync } from "@moodle/lms/core/amd";
import Pending from "@moodle/lms/core/pending";
function OutcomeActionsDropdown(props) {
  const { courseid, outcomeid, outcomename, sitewide, blocked, activitycount, label, items } = props;
  const [open, setOpen] = useState(false);
  const dropdownReference = useRef(null);
  const getTrigger = /* @__PURE__ */ __name(() => dropdownReference.current?.querySelector(".learningoutcomes-actions-trigger"), "getTrigger");
  const selectItem = /* @__PURE__ */ __name((item) => {
    const trigger2 = getTrigger() ?? null;
    setOpen(false);
    const pending = new Pending(`core_course/OutcomeActionsDropdown:${item.action}:${outcomeid}`);
    requireAsync("core_course/learningoutcomes").then(async (learningOutcomes) => {
      if (item.action === "editoutcome") {
        return learningOutcomes.openEditModal(courseid, outcomeid, trigger2);
      }
      return learningOutcomes.confirmRemoveOutcome(
        courseid,
        {
          outcomeid,
          outcomename,
          sitewide,
          blocked,
          activitycount
        },
        trigger2
      );
    }).catch(() => {
      globalThis.location.assign(item.url);
    }).finally(() => {
      pending.resolve();
    });
  }, "selectItem");
  const trigger = /* @__PURE__ */ jsxDEV(
    DropdownTrigger,
    {
      className: "learningoutcomes-actions-trigger",
      label,
      appearance: "subtle",
      size: "md",
      open,
      iconOnly: true,
      startIcon: /* @__PURE__ */ jsxDEV("i", { className: "fa-solid fa-ellipsis-vertical", "aria-hidden": "true" }, void 0, false, {
        fileName: "public/course/js/esm/src/local/learningoutcomes/OutcomeActionsDropdown.tsx",
        lineNumber: 126,
        columnNumber: 24
      }, this)
    },
    void 0,
    false,
    {
      fileName: "public/course/js/esm/src/local/learningoutcomes/OutcomeActionsDropdown.tsx",
      lineNumber: 119,
      columnNumber: 9
    },
    this
  );
  return /* @__PURE__ */ jsxDEV(Dropdown, { ref: dropdownReference, trigger, open, onOpenChange: setOpen, placement: "bottom-end", children: /* @__PURE__ */ jsxDEV("div", { role: "none", className: "learningoutcomes-actions-menu", children: items.map((item) => /* @__PURE__ */ jsxDEV(
    DropdownItemAction,
    {
      label: item.label,
      variant: item.action === "removeoutcome" ? "danger" : "default",
      startIcon: /* @__PURE__ */ jsxDEV("i", { className: item.icon, "aria-hidden": "true" }, void 0, false, {
        fileName: "public/course/js/esm/src/local/learningoutcomes/OutcomeActionsDropdown.tsx",
        lineNumber: 139,
        columnNumber: 36
      }, this),
      onClick: () => {
        selectItem(item);
      }
    },
    item.action,
    false,
    {
      fileName: "public/course/js/esm/src/local/learningoutcomes/OutcomeActionsDropdown.tsx",
      lineNumber: 134,
      columnNumber: 21
    },
    this
  )) }, void 0, false, {
    fileName: "public/course/js/esm/src/local/learningoutcomes/OutcomeActionsDropdown.tsx",
    lineNumber: 132,
    columnNumber: 13
  }, this) }, void 0, false, {
    fileName: "public/course/js/esm/src/local/learningoutcomes/OutcomeActionsDropdown.tsx",
    lineNumber: 131,
    columnNumber: 9
  }, this);
}
__name(OutcomeActionsDropdown, "OutcomeActionsDropdown");
export {
  OutcomeActionsDropdown as default
};
//# sourceMappingURL=OutcomeActionsDropdown.dev.js.map
