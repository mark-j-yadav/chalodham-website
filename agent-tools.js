(function () {
  function register() {
    try {
      var mc = navigator.modelContext;
      if (!mc || typeof mc.registerTool !== "function" || window.__cdMcp) return;
      window.__cdMcp = 1;
      var values = { A: 1, I: 1, J: 1, Q: 1, Y: 1, B: 2, K: 2, R: 2, C: 3, G: 3, L: 3, S: 3, D: 4, M: 4, T: 4, E: 5, H: 5, N: 5, X: 5, U: 6, V: 6, W: 6, O: 7, Z: 7, F: 8, P: 8 };
      mc.registerTool({
        name: "site_pages",
        description: "List the main public ChaloDham pages for travel, kundli and name numerology.",
        inputSchema: { type: "object", properties: {} },
        execute: function () {
          return Promise.resolve({
            content: [{ type: "text", text: "Home https://chalodham.in/\nName numerology https://chalodham.in/name-numerology\nKundli https://chalodham.in/kundli\nTaxi https://chalodham.in/taxi\nHotels https://chalodham.in/hotels\nContact https://chalodham.in/contact\nFull list https://chalodham.in/llms.txt" }],
          });
        },
      });
      mc.registerTool({
        name: "name_number",
        description: "Chaldean compound and root for a personal name in English letters. Does not sell a report or promise wealth.",
        inputSchema: {
          type: "object",
          properties: { name: { type: "string", description: "Full name in English letters" } },
          required: ["name"],
        },
        execute: function (input) {
          var clean = String((input && input.name) || "").toUpperCase().replace(/[^A-Z]/g, "");
          if (clean.length < 2) {
            return Promise.resolve({ isError: true, content: [{ type: "text", text: "Use at least two English letters." }] });
          }
          var compound = 0;
          for (var i = 0; i < clean.length; i++) compound += values[clean[i]] || 0;
          var root = compound;
          while (root > 9 && root !== 11 && root !== 22) {
            var next = 0;
            var digits = String(root);
            for (var j = 0; j < digits.length; j++) next += Number(digits[j]);
            root = next;
          }
          return Promise.resolve({ content: [{ type: "text", text: clean + " compound " + compound + " root " + root }] });
        },
      });
    } catch (error) {
      /* older browsers have no modelContext */
    }
  }
  register();
  document.addEventListener("DOMContentLoaded", register);
})();
