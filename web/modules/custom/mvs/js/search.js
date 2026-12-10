(function () {
  const searchWrapper = document.getElementById("search-wrapper");
  if (!searchWrapper) {
    return;
  }

  const input = searchWrapper.querySelector('input[name="query"]');
  const submit = searchWrapper.querySelector("#submit-search");
  const reset = searchWrapper.querySelector("#reset-search-input");
  const searchTypeMenu = searchWrapper.querySelector("#search-type-menu");
  const searchTypeSummary = searchTypeMenu.querySelector("summary");
  const defaultSearchType = searchTypeMenu.querySelector('input[value="multi"]');
  const searchResults = searchWrapper.querySelector("#search-results");
  let typeSearchPending = false;

  /*
   * Input field events.
   */
  input.addEventListener("input", () => {
    reset.classList.toggle("active", input.value !== "");
  });

  input.addEventListener("keydown", e => {
    if (e.key === "Escape") {
      hideSearchResults();
      input.blur();
    }
  });

  input.addEventListener("focus", () => {
    showSearchResults();
  });

  submit.addEventListener("click", showSearchResults);

  searchTypeMenu.addEventListener("change", e => {
    updateSearchTypeSummary(e.target);
    if (input.value.trim()) {
      searchTypeSummary.focus();
      searchTypeMenu.open = false;
      typeSearchPending = true;
      submitTypeSearch();
    }
  });

  const submitObserver = new MutationObserver(submitTypeSearch);
  submitObserver.observe(submit, {attributes: true, attributeFilter: ["disabled"]});

  searchTypeMenu.addEventListener("click", e => {
    if (e.detail > 0 && e.target.matches('input[type="radio"]')) {
      searchTypeSummary.focus();
      searchTypeMenu.open = false;
    }
  });

  searchTypeMenu.addEventListener("keydown", e => {
    if (e.key === "Escape" && searchTypeMenu.open) {
      searchTypeSummary.focus();
      searchTypeMenu.open = false;
    }
  });

  searchTypeMenu.addEventListener("focusout", e => {
    if (e.relatedTarget && !searchTypeMenu.contains(e.relatedTarget)) {
      searchTypeMenu.open = false;
    }
  });

  /*
   * Reset button events.
   */
  reset.addEventListener("click", () => {
    typeSearchPending = false;
    input.value = "";
    input.blur();
    defaultSearchType.checked = true;
    updateSearchTypeSummary(defaultSearchType);
    searchResults.innerHTML = "";
    hideResetButton();
  });

  /*
   * Document events.
   */
  document.body.addEventListener("click", e => {
    if (!searchTypeMenu.contains(e.target)) {
      searchTypeMenu.open = false;
    }

    if (searchWrapper.contains(e.target)) {
      return;
    }

    if (searchResults.innerHTML.length > 0) {
      hideSearchResults();
    }
  });

  /*
   * Custom functions.
   */
  function hideSearchResults() {
    searchResults.style.display = "none";
  }

  function showSearchResults() {
    searchResults.style.display = "block";
  }

  function hideResetButton() {
    reset.classList.remove("active");
  }

  function updateSearchTypeSummary(option) {
    searchTypeSummary.textContent = option.labels[0].textContent.trim();
  }

  function submitTypeSearch() {
    if (typeSearchPending && !submit.disabled) {
      typeSearchPending = false;
      if (input.value.trim()) {
        submit.click();
      }
    }
  }
})();
