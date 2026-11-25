import{useRef as g,useState as f}from"react";import{Button as w,Dropdown as A,DropdownItemAction as O}from"@moodlehq/design-system";import{requireAsync as b}from"@moodle/lms/core/amd";import y from"@moodle/lms/core/pending";import{jsx as o}from"react/jsx-runtime";/**
 * The add dropdown shown above the course learning outcomes.
 *
 * The page renders it for anyone who may manage learning outcomes, whether or not editing is on.
 *
 * @module     core_course/local/learningoutcomes/AddOutcomeDropdown
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */function h({courseid:d,label:i,items:s}){const[n,r]=f(!1),t=g(null),c=()=>t.current?.querySelector(".learningoutcomes-add-trigger"),a=e=>{const u=c()??null;r(!1);const p=new y(`core_course/AddOutcomeDropdown:${e.action}`);b("core_course/learningoutcomes").then(async m=>m.openAddModal(e.action,d,u)).catch(()=>{globalThis.location.assign(e.url)}).finally(()=>{p.resolve()})},l=o(w,{className:["learningoutcomes-add-trigger","mds-dropdown-trigger",n?"mds-dropdown-trigger--open":null].filter(Boolean).join(" "),label:i,variant:"primary",size:"md",startIcon:o("i",{className:"fa-solid fa-plus","aria-hidden":"true"}),endIcon:o("i",{className:"mds-dropdown-trigger__chevron","aria-hidden":"true"})});return o(A,{ref:t,trigger:l,open:n,onOpenChange:r,placement:"bottom-end",children:s.map(e=>o(O,{label:e.label,description:e.description,startIcon:o("i",{className:e.icon,"aria-hidden":"true"}),onClick:()=>{a(e)}},e.action))})}export{h as default};
