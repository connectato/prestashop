/*
 * The delivery panel on the order's back office page: a point picked on the
 * map (the widget's `point-selected`) is posted to the module's controller,
 * which checks and keeps it; its answer replaces the panel (the new point),
 * or its sentence shows above it. The point the order holds already, handed
 * back by the map when it opens on it, is never posted.
 */
(function () {
  'use strict';

  var FIELDS = ['ref', 'carrier', 'carrier_point_id', 'type', 'name', 'address', 'city', 'postal_code', 'country_code'];

  if (window.connectatoDeliveryPanel) {
    return;
  }
  window.connectatoDeliveryPanel = true;

  function show(panel, type, text) {
    var holder = panel.querySelector('[data-connectato-message]');
    var alert = document.createElement('div');
    var line = document.createElement('p');

    if (!holder) {
      return;
    }

    alert.className = 'alert alert-' + type;
    alert.setAttribute('role', 'alert');
    line.className = 'alert-text';
    line.textContent = text;
    alert.appendChild(line);
    holder.replaceChildren(alert);
  }

  /** Refused: the map shows the order's point again (a fresh element, without the pick it holds). */
  function refuse(panel, text) {
    var map = panel.querySelector('pickup-point-map');

    if (map) {
      map.replaceWith(map.cloneNode(false));
    }
    show(panel, 'danger', text);
  }

  document.addEventListener('point-selected', function (event) {
    var panel = event.target instanceof Element ? event.target.closest('[data-connectato-delivery]') : null;
    var point = event.detail || {};
    var body = new FormData();

    if (!panel || !panel.getAttribute('data-url') || point.ref === panel.getAttribute('data-point')) {
      return;
    }

    body.append('id_order', panel.getAttribute('data-order') || '');
    body.append('connectato_token', panel.getAttribute('data-token') || '');
    FIELDS.forEach(function (field) {
      body.append('point[' + field + ']', point[field] === undefined || point[field] === null ? '' : String(point[field]));
    });

    fetch(panel.getAttribute('data-url'), {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (answer) {
        if (answer && answer.panel) {
          panel.outerHTML = answer.panel;
        } else {
          refuse(panel, answer && answer.message ? answer.message : panel.getAttribute('data-failed'));
        }
      })
      .catch(function () {
        refuse(panel, panel.getAttribute('data-failed'));
      });
  });
})();
