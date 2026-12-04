import{useRef as y,useState as O}from"react";import{Dropdown as A,DropdownItemAction as D,DropdownTrigger as T}from"@moodlehq/design-system";import{requireAsync as M}from"@moodle/lms/core/amd";import I from"@moodle/lms/core/pending";import{jsx as o}from"react/jsx-runtime";/**
 * The actions menu shown on every course learning outcome.
 *
 * The page renders it for anyone who may manage learning outcomes, whether or not editing is on.
 *
 * @module     core_course/local/learningoutcomes/OutcomeActionsDropdown
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */function h(a){const{courseid:t,outcomeid:n,outcomename:m,sitewide:l,blocked:d,activitycount:g,label:p,items:b}=a,[r,i]=O(!1),c=y(null),f=()=>c.current?.querySelector(".learningoutcomes-actions-trigger"),v=e=>{const s=f()??null;i(!1);const w=new I(`core_course/OutcomeActionsDropdown:${e.action}:${n}`);M("core_course/learningoutcomes").then(async u=>e.action==="editoutcome"?u.openEditModal(t,n,s):u.confirmRemoveOutcome(t,{outcomeid:n,outcomename:m,sitewide:l,blocked:d,activitycount:g},s)).catch(()=>{globalThis.location.assign(e.url)}).finally(()=>{w.resolve()})};return o(A,{ref:c,trigger:o(T,{className:"learningoutcomes-actions-trigger",label:p,appearance:"subtle",size:"md",open:r,iconOnly:!0,startIcon:o("i",{className:"fa-solid fa-ellipsis-vertical","aria-hidden":"true"})}),open:r,onOpenChange:i,placement:"bottom-end",children:o("div",{role:"none",className:"learningoutcomes-actions-menu",children:b.map(e=>o(D,{label:e.label,variant:e.action==="removeoutcome"?"danger":"default",startIcon:o("i",{className:e.icon,"aria-hidden":"true"}),onClick:()=>{v(e)}},e.action))})})}export{h as default};
