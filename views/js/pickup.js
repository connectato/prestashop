/*
 * Connectato's pickup point map at the checkout: saves each point the buyer
 * picks in a box (`[data-connectato-pickup]`, under a pickup option) with
 * the module's front controller, and holds the delivery form back while a
 * save is on its way, so the step checks the point the buyer sees. The
 * boxes are found by event, never by a lookup at load: a one page checkout
 * draws its carriers again whenever it likes.
 *
 * If the map's loader has not defined its element 10 seconds after the
 * page loaded (blocked, down), each box says so and the rest of the
 * checkout works on: the step refuses the pickup option without a point,
 * any other carrier goes on.
 */
(function () {
  'use strict';

  var ELEMENT = 'pickup-point-map';
  var BOX = '[data-connectato-pickup]';
  var UNAVAILABLE = 'connectato-pickup-unavailable';
  var LOAD_WAIT = 10000;

  /** Saves on their way, by box. */
  var pending = new Map();

  function boxOf(node) {
    return node instanceof Element ? node.closest(BOX) : null;
  }

  function say(box, text) {
    var line = box.querySelector('.connectato-pickup__message');
    if (line) {
      line.textContent = text;
      line.hidden = text === '';
    }
  }

  function save(box, point) {
    var failed = box.getAttribute('data-not-saved') || '';
    var request = fetch(box.getAttribute('data-save-url'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({
        token: box.getAttribute('data-token'),
        option: box.getAttribute('data-option'),
        point: point,
      }),
    })
      .then(function (response) {
        return response.json().catch(function () {
          return {};
        }).then(function (answer) {
          if (!response.ok) {
            throw new Error(answer && typeof answer.error === 'string' ? answer.error : failed);
          }
        });
      })
      .then(
        function () {
          say(box, '');
        },
        function (error) {
          say(box, error instanceof Error && error.message ? error.message : failed);
        }
      )
      .then(function () {
        if (pending.get(box) === request) {
          pending.delete(box);
        }
      });

    pending.set(box, request);
  }

  document.addEventListener('point-selected', function (event) {
    var box = boxOf(event.target);
    if (box && event.detail) {
      save(box, event.detail);
    }
  });

  // The map's input changes are the module's alone: PrestaShop's checkout takes any change in the delivery
  // form for a new carrier and marks the step to do again (the map fills its input on every page it opens).
  // Heard first, on the way down, and stopped there. An emptied input: the point held before is out of reach.
  document.addEventListener('change', function (event) {
    var input = event.target;
    var box = boxOf(input);
    if (!box || !(input instanceof HTMLInputElement) || input.type !== 'hidden') {
      return;
    }

    event.stopPropagation();
    if (input.value === '') {
      save(box, null);
    }
  }, true);

  // The delivery form waits for the saves of its boxes, then goes on as the buyer sent it.
  document.addEventListener('submit', function (event) {
    var form = event.target;
    var waiting = [];
    pending.forEach(function (request, box) {
      if (form instanceof HTMLFormElement && form.contains(box)) {
        waiting.push(request);
      }
    });

    if (waiting.length === 0) {
      return;
    }

    event.preventDefault();
    var submitter = event.submitter || null;
    Promise.all(waiting).then(function () {
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit(submitter);
      } else {
        form.submit();
      }
    });
  }, true);

  // PrestaShop 9.2's one page checkout (ps_onepagecheckout) sends the whole checkout from its own button,
  // its answer naming no reason when the delivery is refused (the step's check runs there too): the
  // chosen pickup option's box says it first, and the button waits for a save on its way.
  document.addEventListener('click', function (event) {
    var button = event.target instanceof Element ? event.target.closest('#opc-pay-button') : null;
    var chosen = button ? document.querySelector('#opc-form input[name="delivery_option"]:checked') : null;
    var option = chosen ? chosen.closest('.js-delivery-option') : null;
    var box = option ? option.querySelector(BOX) : null;
    if (!box) {
      return;
    }

    var input = box.querySelector('input[type="hidden"]');
    if (pending.has(box)) {
      event.preventDefault();
      event.stopPropagation();
      pending.get(box).then(function () {
        button.click();
      });
    } else if (!input || input.value === '') {
      event.preventDefault();
      event.stopPropagation();
      say(box, box.getAttribute('data-no-point') || '');
    }
  }, true);

  // The loader may define its element after the page's load (it can import its code): only a long silence counts.
  window.addEventListener('load', function () {
    if (!window.customElements) {
      document.documentElement.classList.add(UNAVAILABLE);

      return;
    }

    var silence = window.setTimeout(function () {
      document.documentElement.classList.add(UNAVAILABLE);
    }, LOAD_WAIT);

    window.customElements.whenDefined(ELEMENT).then(function () {
      window.clearTimeout(silence);
      document.documentElement.classList.remove(UNAVAILABLE);
    });
  });
})();
