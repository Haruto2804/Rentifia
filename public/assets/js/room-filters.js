const roomBuilding = document.querySelector('[data-room-building]');

if (roomBuilding) {
    roomBuilding.addEventListener('change', () => roomBuilding.form.requestSubmit());

    window.addEventListener('pageshow', () => {
        roomBuilding.value = roomBuilding.dataset.roomBuilding;
    });
}
