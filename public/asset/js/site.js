document.addEventListener('click', async (e) => {

  const btn = e.target.closest('.copy-code');
  if (!btn) return;

  const label = btn.textContent;
  const status = btn.parentElement.querySelector('[role="status"]');

  try {
    await navigator.clipboard.writeText(btn.dataset.code);
    btn.textContent = 'Copied';
    if (status) status.textContent = 'Code copied to clipboard';
  } catch (err) {
    // Clipboard blocked: select the code text so Ctrl/Cmd+C works
    const codeEl = btn.parentElement.querySelector('.code-text');
    if (codeEl) {
      const range = document.createRange();
      range.selectNodeContents(codeEl);
      const sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
    }
    btn.textContent = 'Press Ctrl+C';
  }

  setTimeout(() => { btn.textContent = label; }, 2000);

});
