import{useRef as v,useState as w}from"react";import{Dropdown as O,DropdownItemAction as y,DropdownTrigger as A}from"@moodlehq/design-system";import{requireAsync as D}from"@moodle/lms/core/amd";import T from"@moodle/lms/core/pending";import{jsx as o}from"react/jsx-runtime";/**
 * The actions menu shown on every course learning outcome.
 *
 * The page renders it for anyone who may manage learning outcomes, whether or not editing is on.
 *
 * @module     core_course/local/learningoutcomes/OutcomeActionsDropdown
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */function M(a){const{courseid:t,outcomeid:n,outcomename:m,sitewide:l,label:d,items:g}=a,[r,i]=w(!1),c=v(null),p=()=>c.current?.querySelector(".learningoutcomes-actions-trigger"),b=e=>{const s=p()??null;i(!1);const f=new T(`core_course/OutcomeActionsDropdown:${e.action}:${n}`);D("core_course/learningoutcomes").then(async u=>e.action==="editoutcome"?u.openEditModal(t,n,s):u.confirmRemoveOutcome(t,{outcomeid:n,outcomename:m,sitewide:l},s)).catch(()=>{globalThis.location.assign(e.url)}).finally(()=>{f.resolve()})};return o(O,{ref:c,trigger:o(A,{className:"learningoutcomes-actions-trigger",label:d,appearance:"subtle",size:"md",open:r,iconOnly:!0,startIcon:o("i",{className:"fa-solid fa-ellipsis-vertical","aria-hidden":"true"})}),open:r,onOpenChange:i,placement:"bottom-end",children:o("div",{role:"none",className:"learningoutcomes-actions-menu",children:g.map(e=>o(y,{label:e.label,variant:e.action==="removeoutcome"?"danger":"default",startIcon:o("i",{className:e.icon,"aria-hidden":"true"}),onClick:()=>{b(e)}},e.action))})})}export{M as default};
