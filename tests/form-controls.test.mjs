import test from 'node:test';
import assert from 'node:assert/strict';
import { calendarDays, controlLabel, dateValue, localDate, matchingOptions, pickerValue, shiftMonth, withinRange } from '../resources/js/control-values.js';
import { setPasswordVisibility } from '../resources/js/password-controls.js';

test('calendar grids handle leap years, adjacent months and year boundaries without shifting dates', () => {
    const grid=calendarDays(2024,2);
    assert.equal(grid.length,42);
    assert.ok(grid.some(day=>day.value==='2024-02-29'&&day.current));
    assert.equal(calendarDays(2025,2).some(day=>day.value==='2025-02-29'),false);
    assert.deepEqual(shiftMonth(2026,12,1),{year:2027,month:1});
    assert.deepEqual(shiftMonth(2026,1,-1),{year:2025,month:12});
    assert.deepEqual(shiftMonth(1,1,-1),{year:1,month:1});
    assert.deepEqual(shiftMonth(9999,12,1),{year:9999,month:12});
    assert.equal(dateValue(localDate(2026,12,31)),'2026-12-31');
});
test('picker values retain the original ISO date, month and local-time formats used by Laravel',()=>{
    const date=localDate(2026,12,31);
    assert.equal(pickerValue(date,'date'),'2026-12-31');
    assert.equal(pickerValue(date,'month'),'2026-12');
    assert.equal(pickerValue(date,'datetime-local',0,5),'2026-12-31T00:05');
    assert.equal(pickerValue(date,'time',23,59),'23:59');
    assert.equal(controlLabel('2026-12','month'),'December 2026');
    assert.equal(controlLabel('','date'),'Choose date');
    assert.equal(withinRange('2026-12-15','2026-12-10','2026-12-20'),true);
    assert.equal(withinRange('2026-12-21','2026-12-10','2026-12-20'),false);
});
test('searchable dropdowns match labels without changing values or exposing hidden options',()=>{
    const options=[{textContent:'Production',value:'production'},{textContent:'Operations',value:'operations'},{textContent:'Hidden option',value:'hidden',hidden:true}];
    assert.deepEqual(matchingOptions(options,' PRODUC '),[options[0]]);
    assert.equal(matchingOptions(options).length,2);
    assert.equal(options[0].value,'production');
});
test('password eye controls toggle visibility and accessible labels without changing the password',()=>{
    const attrs={}; const button={setAttribute:(name,value)=>{attrs[name]=value;}};
    const input={type:'password',value:'private-fixture-password'};
    setPasswordVisibility(button,input,true);
    assert.equal(input.type,'text'); assert.equal(attrs['aria-label'],'Hide password'); assert.equal(attrs['aria-pressed'],'true');
    setPasswordVisibility(button,input,false);
    assert.equal(input.type,'password'); assert.equal(attrs['aria-label'],'Show password'); assert.equal(input.value,'private-fixture-password');
    assert.doesNotThrow(()=>setPasswordVisibility(button,null,true));
});
