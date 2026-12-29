// Todo funciona sin JavaScript. Esto solo ahorra algún clic.
document.documentElement.classList.add("js");

// Los filtros se aplican al cambiarlos, sin botón.
for (const form of document.querySelectorAll("[data-autosubmit]")) {
  form.addEventListener("change", () => form.requestSubmit());
}

// Al elegir el cliente, la lista de equipos enseña solo los suyos.
for (const customer of document.querySelectorAll("select[data-filters]")) {
  const equipment = document.getElementById(customer.dataset.filters);
  const all = [...equipment.options];
  const filter = () => {
    const chosen = equipment.selectedOptions[0];
    equipment.replaceChildren(...all.filter((o) => !o.dataset.customer || o.dataset.customer === customer.value));
    equipment.value = [...equipment.options].includes(chosen) ? chosen.value : "";
  };
  customer.addEventListener("change", filter);
  filter();
}

// Entrar en la demo con un clic.
for (const button of document.querySelectorAll("[data-demo]")) {
  button.addEventListener("click", () => {
    const form = document.getElementById("login");
    form.elements.email.value = button.dataset.demo;
    form.elements.password.value = "demo";
    form.requestSubmit();
  });
}
