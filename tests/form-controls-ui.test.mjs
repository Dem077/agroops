import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import * as values from '../resources/js/control-values.js';

function page(kind='select') {
    let document;
    class Element extends EventTarget {
        nodeType=1; className=''; childNodes=[]; parentElement=null; dataset={}; style={}; attrs={}; _text=''; _value=''; type=''; disabled=false; readOnly=false; min=''; max=''; required=false; scrollHeight=360;
        constructor(tag) {super();this.tagName=tag.toUpperCase();this.classList={contains:name=>this.className.split(' ').includes(name),add:name=>{if(!this.classList.contains(name))this.className+=' '+name;},toggle:(name,on)=>{const set=new Set(this.className.split(' ').filter(Boolean));if(on===undefined?!set.has(name):on)set.add(name);else set.delete(name);this.className=[...set].join(' ');}};}
        get isConnected(){return this===document.body||Boolean(this.parentElement?.isConnected);}
        get children(){return this.childNodes.filter(node=>node.nodeType===1);}
        get textContent(){return this._text+this.childNodes.map(node=>node.textContent).join('');}
        set textContent(value){this._text=value;this.replaceChildren();}
        get value(){return this._value;}
        set value(value){this._value=value;if(this.options)this.options.forEach(option=>{option.selected=option.value===value;});}
        get selectedOptions(){return this.options?.filter(option=>option.selected)||[];}
        append(...nodes){nodes.forEach(node=>{node.remove();node.parentElement=this;this.childNodes.push(node);});}
        before(node){const parent=this.parentElement;const index=parent.childNodes.indexOf(this);node.parentElement=parent;parent.childNodes.splice(index,0,node);}
        replaceChildren(...nodes){this.childNodes.forEach(node=>{if(node.contains?.(document?.activeElement))document.activeElement=document.body;node.parentElement=null;});this.childNodes=[];this.append(...nodes);}
        remove(){if(this.parentElement){this.parentElement.childNodes=this.parentElement.childNodes.filter(node=>node!==this);this.parentElement=null;}}
        contains(node){return node===this||this.children.some(child=>child.contains(node));}
        matches(selector){return selector.split(',').some(part=>{part=part.trim();if(part.startsWith('.'))return this.classList.contains(part.slice(1));const data=part.match(/^\[data-date="([^"]+)"\]$/);if(data)return this.dataset.date===data[1];const attr=part.match(/^\[([^=]+)="([^"]+)"\]$/);if(attr)return this.getAttribute(attr[1])===attr[2];if(part==='dialog[open]')return this.tagName==='DIALOG'&&this.open;const input=part.match(/^input\[type="([^"]+)"\]$/);if(input)return this.tagName==='INPUT'&&this.type===input[1];return this.tagName.toLowerCase()===part;});}
        closest(selector){let node=this;while(node){if(node.matches(selector))return node;node=node.parentElement;}return null;}
        querySelectorAll(selector){return this.children.flatMap(child=>[...(child.matches(selector)?[child]:[]),...child.querySelectorAll(selector)]);}
        querySelector(selector){return this.querySelectorAll(selector)[0]||null;}
        setAttribute(key,value){this.attrs[key]=String(value);}
        getAttribute(key){return this.attrs[key]??null;}
        removeAttribute(key){delete this.attrs[key];}
        getBoundingClientRect(){return {width:240,left:20,top:100,bottom:144};}
        focus(){document.activeElement=this;}
        scrollIntoView(){}
    }
    document=new EventTarget();document.body=new Element('body');document.activeElement=document.body;
    document.createElement=tag=>new Element(tag);document.createElementNS=(_,tag)=>new Element(tag);document.querySelectorAll=selector=>document.body.querySelectorAll(selector);
    const form=new Element('form'),native=new Element(kind==='select'?'select':'input');native.type=kind;native.name=kind==='select'?'department':'due_date';native.labels=[{childNodes:[{nodeType:3,textContent:kind==='select'?'Department':'Due date'}]}];
    if(kind==='select'){native.options=[['','All departments'],['production','Production'],['operations','Operations']].map(([value,textContent])=>({value,textContent,selected:!value,hidden:false,disabled:false,parentElement:null}));native.value='';}
    else native.value='2026-12-15';
    form.append(native);document.body.append(form);
    const window={innerWidth:1024,innerHeight:768,addEventListener(){}};
    const context={...values,document,window,Event,Intl,Date,queueMicrotask,setTimeout:()=>0,MutationObserver:class{observe(){}}};
    const source=readFileSync(new URL('../resources/js/form-controls.js',import.meta.url),'utf8').replace(/^import .*;\n/m,'').replace('export function enhanceControls','function enhanceControls');
    runInNewContext(source,context);
    const trigger=form.querySelector('.control-trigger');
    return {native,trigger,document,form,context};
}
const click=element=>element.dispatchEvent(new Event('click',{cancelable:true}));
const key=(element,value)=>{const event=new Event('keydown',{cancelable:true});Object.defineProperty(event,'key',{value});element.dispatchEvent(event);};

test('custom dropdown selection retains the native field and dispatches input/change for autosave',()=>{
    const app=page();let inputs=0,changes=0;
    app.native.addEventListener('input',()=>inputs++);app.native.addEventListener('change',()=>changes++);
    click(app.trigger);
    const options=app.document.body.querySelector('.select-options').children;
    click(options[2]);
    assert.equal(app.native.value,'operations');assert.equal(app.native.name,'department');
    assert.equal(inputs,1);assert.equal(changes,1);
    assert.match(app.trigger.textContent,/Operations/);
    assert.equal(app.trigger.getAttribute('aria-expanded'),'false');
});
test('custom dropdown supports arrow and enter selection with accessible combobox state',()=>{
    const app=page();key(app.trigger,'ArrowDown');key(app.trigger,'ArrowDown');key(app.trigger,'Enter');
    assert.equal(app.native.value,'production');assert.equal(app.trigger.getAttribute('role'),'combobox');
    assert.equal(app.document.activeElement,app.trigger);
});
test('custom calendar commits ISO values, enforces date limits and retains focus across month navigation',()=>{
    const app=page('date');app.native.min='2026-12-10';app.native.max='2026-12-20';
    click(app.trigger);
    let popup=app.document.body.querySelector('.calendar-popup');
    assert.equal(popup.querySelector('[data-date="2026-12-09"]').disabled,true);
    click(popup.querySelector('[data-date="2026-12-18"]'));
    assert.equal(app.native.value,'2026-12-18');assert.match(app.trigger.textContent,/18 Dec 2026/);
    click(app.trigger);popup=app.document.body.querySelector('.calendar-popup');
    click(popup.querySelector('.calendar-heading').children[2]);
    assert.match(popup.querySelector('.calendar-title').textContent,/January 2027/);
    assert.equal(popup.contains(app.document.activeElement),true);
});
