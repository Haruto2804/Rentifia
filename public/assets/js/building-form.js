const addFloor = document.getElementById('add-floor');
const floorFields = document.getElementById('new-floor-fields');
const floorTemplate = document.getElementById('new-floor-template');

addFloor.addEventListener('click', () => {
    const field = floorTemplate.content.cloneNode(true);
    const input = field.querySelector('input');
    floorFields.append(field);
    input.focus();
});
