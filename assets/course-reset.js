// Course reset panel: ask "are you sure?" before a reset is sent, because a
// reset wipes the referee's progress and quiz results and cannot be undone.
document.addEventListener('submit', function (event) {
  var form = event.target;
  if (!form.closest || !form.closest('.bw-course-reset') || !form.dataset.confirm) {
    return;
  }
  if (!window.confirm(form.dataset.confirm)) {
    event.preventDefault();
  }
});
