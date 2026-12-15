// Drag and drop for the 3MF file field. Without this script the plain file field still works.
(function () {
  'use strict';

  var zone = document.querySelector('[data-dropzone]');
  if (!zone) {
    return;
  }
  var input = zone.querySelector('input[type="file"]');
  var status = zone.querySelector('.dropzone-status');
  var choice = document.getElementById('model_3mf');
  var depth = 0;

  function say(text, isError) {
    status.textContent = text;
    status.classList.toggle('is-error', Boolean(isError));
  }

  function size(bytes) {
    if (bytes < 1048576) {
      return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }
    return (bytes / 1048576).toFixed(1) + ' MB';
  }

  function isThreeMf(file) {
    return /\.3mf$/i.test(file.name);
  }

  function chosen() {
    var file = input.files && input.files[0];
    if (!file) {
      say('', false);
      return;
    }
    if (choice) {
      choice.checked = true;
    }
    say('Selected: ' + file.name + ' (' + size(file.size) + ')', false);
  }

  function hasFiles(event) {
    var types = event.dataTransfer ? event.dataTransfer.types : [];
    return Array.prototype.indexOf.call(types, 'Files') !== -1;
  }

  zone.addEventListener('dragenter', function (event) {
    if (!hasFiles(event)) {
      return;
    }
    event.preventDefault();
    depth += 1;
    zone.classList.add('is-dragover');
  });

  zone.addEventListener('dragover', function (event) {
    if (!hasFiles(event)) {
      return;
    }
    event.preventDefault();
    event.dataTransfer.dropEffect = 'copy';
  });

  zone.addEventListener('dragleave', function () {
    depth = Math.max(0, depth - 1);
    if (depth === 0) {
      zone.classList.remove('is-dragover');
    }
  });

  zone.addEventListener('drop', function (event) {
    event.preventDefault();
    depth = 0;
    zone.classList.remove('is-dragover');
    var files = event.dataTransfer ? event.dataTransfer.files : null;
    if (!files || files.length === 0) {
      return;
    }
    if (files.length > 1) {
      say('Drop one file at a time.', true);
      return;
    }
    if (!isThreeMf(files[0])) {
      say(files[0].name + ' is not a .3mf file.', true);
      return;
    }
    var transfer = new DataTransfer();
    transfer.items.add(files[0]);
    input.files = transfer.files;
    chosen();
  });

  input.addEventListener('change', chosen);

  // A file dropped next to the zone should not make the browser leave the page.
  ['dragover', 'drop'].forEach(function (type) {
    window.addEventListener(type, function (event) {
      if (hasFiles(event) && !zone.contains(event.target)) {
        event.preventDefault();
      }
    });
  });

  chosen();
}());
