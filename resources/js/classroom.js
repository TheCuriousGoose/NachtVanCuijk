// The classroom field is only relevant for participants (not for visitors).
const visitorSelect = document.querySelector('[data-visitor-select]');
const classroomField = document.querySelector('[data-classroom-field]');

if (visitorSelect && classroomField) {
    const participantValues = ['0', 'false'];

    const syncClassroom = () => {
        const isParticipant = participantValues.includes(visitorSelect.value);

        classroomField.hidden = !isParticipant;
        // A disabled select is not submitted, so visitors never send a classroom.
        classroomField.querySelectorAll('select').forEach((select) => {
            select.disabled = !isParticipant;
        });
    };

    visitorSelect.addEventListener('change', syncClassroom);
    // Browsers may restore form values after going back in history.
    window.addEventListener('pageshow', syncClassroom);
    // The server renders old() input as selected, so this also covers validation errors.
    syncClassroom();
}
