'use strict';

/* Every page works without this file. It adds loading states, saving in place and small comforts. */
(function () {
  const text = document.body.dataset;
  const SLOW_AFTER = 10000;
  let restore = null;

  function release() {
    if (restore) {
      restore();
      restore = null;
    }
  }

  document.addEventListener('submit', function (event) {
    const form = event.target;
    const button = event.submitter;
    if (event.defaultPrevented || !button) {
      return;
    }
    if (form.dataset.sending === 'yes') {
      event.preventDefault();
      return;
    }
    form.dataset.sending = 'yes';

    const label = Array.from(button.childNodes);
    button.style.width = button.offsetWidth + 'px';
    button.setAttribute('aria-disabled', 'true');
    button.replaceChildren(button.dataset.busy || text.loading);

    const note = document.createElement('p');
    note.className = 'busy-note';
    note.setAttribute('role', 'status');
    button.after(note);

    const timer = window.setTimeout(function () {
      const retry = document.createElement('a');
      retry.href = '#';
      retry.textContent = text.retry;
      retry.addEventListener('click', function (click) {
        click.preventDefault();
        release();
        form.requestSubmit(button);
      });
      note.append(text.slow + ' ', retry);
    }, SLOW_AFTER);

    restore = function () {
      window.clearTimeout(timer);
      note.remove();
      button.replaceChildren(...label);
      button.removeAttribute('aria-disabled');
      button.style.width = '';
      delete form.dataset.sending;
    };
  });

  /* Intake forms: a step is saved without leaving the page, so a lost connection loses nothing. */
  document.querySelectorAll('form[data-save]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      const button = event.submitter;
      if (button && button.hasAttribute('formaction')) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      if (form.dataset.sending === 'yes') {
        return;
      }
      form.dataset.sending = 'yes';
      const main = form.querySelector('button[type="submit"]:not([formaction])');
      const label = main.textContent;
      main.style.width = main.offsetWidth + 'px';
      main.textContent = main.dataset.busy;
      main.setAttribute('aria-disabled', 'true');
      let note = form.querySelector('.save-note');
      if (!note) {
        note = document.createElement('p');
        note.setAttribute('role', 'status');
        main.closest('p').before(note);
      }
      note.className = 'save-note';
      note.textContent = main.dataset.busy;
      const again = function (message) {
        note.className = 'save-note bad';
        note.textContent = message;
        main.textContent = label;
        main.style.width = '';
        main.removeAttribute('aria-disabled');
        delete form.dataset.sending;
      };
      const stop = new AbortController();
      const timer = window.setTimeout(function () { stop.abort(); }, 3 * SLOW_AFTER);
      fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}, credentials: 'same-origin', signal: stop.signal})
        .then(function (response) {
          window.clearTimeout(timer);
          if (response.ok && (response.headers.get('Content-Type') || '').startsWith('application/json')) {
            return response.json().then(function (answer) {
              note.className = 'save-note saved';
              note.textContent = form.dataset.saved;
              window.location.assign(answer.next);
            });
          }
          if (response.status >= 500) {
            throw new Error('server');
          }
          /* A question was missed or the form is closed: send it the ordinary way and show that page. */
          delete form.dataset.sending;
          form.submit();
        })
        .catch(function () { again(form.dataset.error); });
    });
  });

  /* A question that depends on an earlier answer appears when that answer is chosen. */
  document.querySelectorAll('[data-show-if]').forEach(function (part) {
    const rule = part.dataset.showIf.split('=');
    const inputs = document.querySelectorAll('[name="q_' + rule[0] + '"], [name="q_' + rule[0] + '[]"]');
    if (inputs.length === 0) {
      return;
    }
    const update = function () {
      part.hidden = !Array.from(inputs).some(function (input) {
        return input.value === rule[1] && (input.checked || !/^(radio|checkbox)$/.test(input.type));
      });
    };
    inputs.forEach(function (input) { input.addEventListener('change', update); });
    update();
  });

  document.querySelectorAll('[data-shown-by]').forEach(function (part) {
    const box = document.getElementById(part.dataset.shownBy);
    if (box) {
      const update = function () { part.hidden = !box.checked; };
      box.addEventListener('change', update);
      update();
    }
  });

  /* The list of problems gets the focus, so that it is read out and one Tab from the first field. */
  const problem = document.querySelector('[data-focus]');
  if (problem) {
    problem.focus();
  }

  /* On phones, days and practitioners are shown one at a time with buttons to move between them. */
  const phone = window.matchMedia('(max-width: 639px)');
  let place = 0;
  function oneAtATime() {
    document.querySelectorAll('[data-one]').forEach(function (list) {
      const parts = Array.from(list.children).filter(function (part) { return part.tagName === 'SECTION'; });
      const old = list.previousElementSibling;
      if (old && old.classList.contains('one-nav')) {
        old.remove();
      }
      if (!phone.matches || parts.length < 2) {
        parts.forEach(function (part) { part.hidden = false; });
        return;
      }
      const nav = document.createElement('div');
      nav.className = 'one-nav';
      const buttons = [[-1, list.dataset.previous], [1, list.dataset.next]].map(function (item) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button--outline';
        button.textContent = item[1];
        button.addEventListener('click', function () {
          show(place + item[0]);
          const heading = parts[place].querySelector('h2, h3');
          heading.tabIndex = -1;
          heading.focus();
        });
        nav.append(button);
        return button;
      });
      const show = function (index) {
        place = Math.max(0, Math.min(index, parts.length - 1));
        parts.forEach(function (part, number) { part.hidden = number !== place; });
        buttons.forEach(function (button, side) {
          const neighbour = parts[place + (side === 0 ? -1 : 1)];
          button.style.visibility = neighbour ? '' : 'hidden';
          if (neighbour && list.dataset.one === 'names') {
            button.textContent = (side === 0 ? '\u2039 ' : '') + neighbour.querySelector('h2, h3').textContent + (side === 0 ? '' : ' \u203a');
          }
        });
      };
      list.before(nav);
      show(place);
    });
  }
  phone.addEventListener('change', oneAtATime);
  oneAtATime();

  /* Booking page: choosing a service or person shows its times at once; weeks load in place. */
  const times = document.querySelector('[data-times]');
  function loadTimes(query, address, moveFocus) {
    times.classList.add('is-loading');
    times.setAttribute('aria-busy', 'true');
    fetch(times.dataset.times + query, {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
      .then(function (response) {
        if (!response.ok) {
          throw new Error(String(response.status));
        }
        return response.json();
      })
      .then(function (answer) {
        /* Made by our own template, where every value is escaped. */
        times.innerHTML = answer.html;
        window.history.replaceState(null, '', address);
        place = 0;
        oneAtATime();
        const heading = times.querySelector('h3, p');
        if (moveFocus && heading) {
          heading.tabIndex = -1;
          heading.focus();
        }
      })
      .catch(function () {
        const note = document.createElement('p');
        note.className = 'bad';
        note.textContent = times.dataset.error;
        const again = document.createElement('a');
        again.href = address;
        again.textContent = text.retry;
        times.replaceChildren(note, again);
      })
      .finally(function () {
        times.classList.remove('is-loading');
        times.removeAttribute('aria-busy');
      });
  }
  if (times) {
    times.addEventListener('click', function (event) {
      const link = event.target.closest('a[data-week]');
      if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        event.preventDefault();
        loadTimes(new URL(link.href).search, link.href, true);
      }
    });
  }
  document.querySelectorAll('form[data-auto]').forEach(function (form) {
    form.addEventListener('change', function () {
      const query = '?' + new URLSearchParams(new FormData(form));
      if (times) {
        loadTimes(query, new URL(form.action).pathname + query, false);
        const join = times.parentElement.querySelector('a[href*="/waitlist?"]');
        if (join) {
          join.href = join.href.replace(/service=\d+/, 'service=' + new FormData(form).get('service'));
        }
      } else {
        form.requestSubmit();
      }
    });
  });

  /* Today: fetched again every minute, unless the person is in the middle of something. */
  const board = document.querySelector('[data-refresh]');
  if (board) {
    window.setInterval(function () {
      if (document.hidden || board.contains(document.activeElement)) {
        return;
      }
      fetch(window.location.href, {credentials: 'same-origin'}).then(function (response) {
        return response.ok && !response.redirected ? response.text() : null;
      }).then(function (page) {
        const fresh = page && new DOMParser().parseFromString(page, 'text/html').querySelector('[data-refresh]');
        if (fresh) {
          fresh.querySelectorAll('.visit--new').forEach(function (item) { item.classList.remove('visit--new'); });
          board.replaceChildren(...fresh.childNodes);
          oneAtATime();
        }
      }).catch(function () {});
    }, Number(board.dataset.refresh) * 1000);
  }

  /* After payment: look again every 3 seconds for up to 30. */
  const wait = document.querySelector('[data-wait]');
  if (wait) {
    let tries = 0;
    const look = window.setInterval(function () {
      tries += 1;
      if (tries >= 10) {
        window.clearInterval(look);
      }
      fetch(wait.dataset.wait, {credentials: 'same-origin'}).then(function (response) { return response.text(); }).then(function (page) {
        if (page.includes('id="content"') && !page.includes('data-wait=')) {
          window.location.assign('/app/plan');
        }
      }).catch(function () {});
    }, 3000);
  }

  /* Demo only: sample translations, with the wait that a real service might have. */
  document.querySelectorAll('form[data-translate]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      event.stopPropagation();
      const box = form.querySelector('.translation');
      const button = form.querySelector('button');
      if (button.getAttribute('aria-disabled') === 'true') {
        return;
      }
      button.setAttribute('aria-disabled', 'true');
      box.textContent = form.dataset.working;
      fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}, credentials: 'same-origin'})
        .then(function (response) {
          if (!response.ok) {
            throw new Error(String(response.status));
          }
          return response.json();
        })
        .then(function (answer) {
          return new Promise(function (resolve) { window.setTimeout(function () { resolve(answer); }, answer.wait * 1000); });
        })
        .then(function (answer) {
          const tag = document.createElement('span');
          tag.className = 'tag tag--demo';
          tag.textContent = answer.label;
          const notice = document.createElement('small');
          notice.textContent = answer.notice;
          const result = document.createElement('span');
          result.textContent = answer.text;
          if (answer.outcome === 'found') {
            result.lang = 'en-CA';
          }
          box.replaceChildren(tag, ' ', notice, document.createElement('br'), result);
        })
        .catch(function () { box.textContent = form.dataset.failed; })
        .finally(function () { button.removeAttribute('aria-disabled'); });
    });
  });

  /* Speaking: only voices that live on this device are used, so nothing is sent anywhere. */
  const speech = window.speechSynthesis;
  function voiceFor(language) {
    const short = {'pa': 'pa', 'zh-Hans': 'zh', 'hi': 'hi', 'es': 'es'}[language] || language.slice(0, 2);
    const own = speech ? speech.getVoices().filter(function (voice) { return voice.localService && voice.lang.replace('_', '-').startsWith(short); }) : [];
    return own.find(function (voice) { return voice.lang.replace('_', '-') === language; }) || own[0] || null;
  }
  function speak(words, language, after) {
    const voice = voiceFor(language);
    if (!voice) {
      return false;
    }
    speech.cancel();
    const line = new SpeechSynthesisUtterance(words);
    line.voice = voice;
    line.lang = voice.lang;
    line.onend = after || null;
    line.onerror = after || null;
    speech.speak(line);
    return true;
  }
  document.querySelectorAll('[data-speak]').forEach(function (button) {
    button.addEventListener('click', function () { speak(button.textContent, button.dataset.speak); });
  });

  /* The assistant: answers appear in place, are read aloud, and keys 1 to 6 choose. */
  const line = document.querySelector('form[data-agent]');
  if (line) {
    const handset = line.closest('.handset');
    const talk = handset.querySelector('[data-talk]');
    const picks = line.querySelector('[data-picks]');
    const words = line.querySelector('#say');
    const sound = line.querySelector('[data-sound]');
    const mic = line.querySelector('[data-mic]');
    const isPhone = line.dataset.phone === '1';
    let busy = false;
    let loud = isPhone;
    talk.scrollTop = talk.scrollHeight;
    const add = function (who, text) {
      const bubble = document.createElement('p');
      bubble.className = 'bubble bubble--' + who;
      const name = document.createElement('span');
      name.className = 'hidden-label';
      name.textContent = (who === 'agent' ? line.dataset.agentName : line.dataset.callerName) + ': ';
      bubble.append(name, text);
      talk.append(bubble);
      talk.scrollTop = talk.scrollHeight;
    };
    const read = function (text) {
      if (loud && speak(text, line.dataset.voice, function () { handset.classList.remove('is-speaking'); })) {
        handset.classList.add('is-speaking');
      }
    };
    const say = function (text) {
      if (busy || text.trim() === '' || line.hidden) {
        return;
      }
      busy = true;
      const body = new FormData(line);
      body.set('text', text);
      fetch(line.action, {method: 'POST', body: body, headers: {Accept: 'application/json'}, credentials: 'same-origin'})
        .then(function (response) {
          if (!response.ok || response.redirected) {
            throw new Error(String(response.status));
          }
          return response.json();
        })
        .then(function (answer) {
          answer.lines.forEach(function (one) { add(one.who, one.text); });
          read(answer.lines.filter(function (one) { return one.who === 'agent'; }).map(function (one) { return one.text; }).join(' '));
          picks.replaceChildren(...answer.choices.map(function (choice, index) {
            const button = document.createElement('button');
            button.type = 'submit';
            button.name = 'text';
            button.value = String(index + 1);
            if (isPhone) {
              const key = document.createElement('kbd');
              key.textContent = String(index + 1);
              button.append(key, ' ');
            }
            button.append(choice);
            return button;
          }));
          words.value = '';
          if (answer.ended) {
            line.hidden = true;
            handset.querySelector('[data-state]').textContent = line.dataset.ended;
            handset.querySelector('.handset__end button').focus();
          } else {
            words.focus({preventScroll: true});
          }
        })
        .catch(function () { add('agent', line.dataset.error); })
        .finally(function () { busy = false; });
    };
    line.addEventListener('submit', function (event) {
      event.preventDefault();
      event.stopPropagation();
      say(event.submitter && event.submitter.value && event.submitter.name === 'text' ? event.submitter.value : words.value);
    });
    document.querySelectorAll('[data-say]').forEach(function (button) {
      button.addEventListener('click', function () { say(button.textContent); });
    });
    if (sound && speech) {
      const show = function () { sound.hidden = !voiceFor(line.dataset.voice); };
      show();
      speech.addEventListener('voiceschanged', show);
      sound.addEventListener('click', function () {
        loud = !loud;
        sound.setAttribute('aria-pressed', String(loud));
        if (!loud) {
          speech.cancel();
          handset.classList.remove('is-speaking');
        }
      });
      const first = Array.from(talk.querySelectorAll('.bubble--agent')).pop();
      window.setTimeout(function () { read(Array.from(talk.querySelectorAll('.bubble--agent')).slice(talk.children.length < 3 ? 0 : -1).map(function (one) { return one.lastChild.textContent; }).join(' ')); }, 400);
      window.addEventListener('pagehide', function () { speech.cancel(); });
      if (!first) {
        loud = false;
      }
    }
    const Listener = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (mic && Listener) {
      mic.hidden = false;
      line.querySelector('[data-mic-note]').hidden = false;
      const label = mic.lastChild.textContent;
      let ear = null;
      const stop = function () {
        ear = null;
        handset.classList.remove('is-listening');
        mic.lastChild.textContent = label;
      };
      mic.addEventListener('click', function () {
        if (ear) {
          ear.stop();
          return;
        }
        if (speech) {
          speech.cancel();
        }
        ear = new Listener();
        ear.lang = line.dataset.voice;
        ear.onresult = function (event) { say(event.results[0][0].transcript); };
        ear.onerror = stop;
        ear.onend = stop;
        handset.classList.add('is-listening');
        mic.lastChild.textContent = line.dataset.listening;
        ear.start();
      });
    }
  } else {
    document.querySelectorAll('[data-say]').forEach(function (button) {
      button.addEventListener('click', function () {
        const start = document.querySelector('.handset__start button');
        if (start) {
          start.focus();
        }
      });
    });
  }

  /* Video visit: the camera picture is shown on this page only. */
  const stage = document.querySelector('[data-video]');
  if (stage && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
    const button = stage.querySelector('[data-camera]');
    const picture = stage.querySelector('[data-self]');
    const none = stage.querySelector('[data-self-off]');
    const name = button.querySelector('span');
    button.hidden = false;
    const off = function () {
      if (picture.srcObject) {
        picture.srcObject.getTracks().forEach(function (track) { track.stop(); });
        picture.srcObject = null;
      }
      picture.hidden = true;
      none.hidden = false;
      name.textContent = stage.dataset.on;
    };
    button.addEventListener('click', function () {
      if (picture.srcObject) {
        off();
        return;
      }
      navigator.mediaDevices.getUserMedia({video: true, audio: false}).then(function (stream) {
        picture.srcObject = stream;
        picture.hidden = false;
        none.hidden = true;
        name.textContent = stage.dataset.off;
        return picture.play();
      }).catch(function () {
        off();
        document.querySelector('[data-video-note]').textContent = stage.dataset.refused;
      });
    });
    window.addEventListener('pagehide', off);
  }

  if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('/sw.js').catch(function () {});
  }

  document.querySelectorAll('[data-copy]').forEach(function (button) {
    if (navigator.clipboard) {
      button.hidden = false;
      button.addEventListener('click', function () {
        navigator.clipboard.writeText(document.querySelector(button.dataset.copy).href).then(function () {
          button.textContent = button.dataset.copied;
        });
      });
    }
  });

  document.querySelectorAll('[data-print]').forEach(function (button) {
    button.hidden = false;
    button.addEventListener('click', function () { window.print(); });
  });

  /* The browser's Back button may bring the page back exactly as it was left. */
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
      release();
    }
  });

  document.querySelectorAll('a[data-back]').forEach(function (link) {
    if (window.history.length > 1) {
      link.textContent = link.dataset.back;
      link.addEventListener('click', function (event) {
        event.preventDefault();
        window.history.back();
      });
    }
  });
}());
