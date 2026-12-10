"""A loopback HTTPS server for the update check's tests (maintenance task 7). Nothing leaves the machine: it listens on
127.0.0.1, on a port the OS chooses, and answers GitHub's "latest release" request the way the test sets it, so the
game's configuration file can name it (UPDATE_CHECK_URL, with the test CA as UPDATE_CHECK_CAFILE). It never connects
anywhere itself.

Each connection is counted (`connections`), timed from its accept to its end (`durations`, in seconds: how long the
client held it), and each request kept as received (`requests`: the request line and the header lines, in order), so a
test can prove that no connection was made, what one sent, and when the client gave up.

Modes:
- 'answer': TLS, then one HTTP answer: `answer` (bytes, the whole response as sent), else `release` (a dict, sent as
  JSON with a Content-Length), each set by the test before the game asks; or, when `answers` is set (maintenance task
  57, the compatible list's download), the answer it holds for the request's path, and 404 for any other path;
- 'silent': accepts the connection and never says a word (no TLS handshake either).

The certificate comes from tests/support/smtp_certificates.php, made fresh by the test: localhost.pem for the right
name, wrongname.pem for another name, untrusted.pem from a CA the game is not told to trust.
"""
import json
import socket
import ssl
import threading
import time


def json_answer(release, status='200 OK', content_type='application/json; charset=utf-8', extra=b''):
    """A whole HTTP answer carrying `release` (a dict, or bytes as they are) as its body, with a Content-Length."""
    body = release if isinstance(release, bytes) else json.dumps(release).encode()
    head = (f'HTTP/1.1 {status}\r\nContent-Type: {content_type}\r\nContent-Length: {len(body)}\r\nConnection: close\r\n').encode()
    return head + extra + b'\r\n' + body


NOT_FOUND = b'HTTP/1.1 404 Not Found\r\nContent-Type: text/plain\r\nContent-Length: 9\r\nConnection: close\r\n\r\nNot found'


def text_answer(body, content_type='text/plain; charset=utf-8'):
    """A whole HTTP 200 answer carrying `body` (bytes) as GitHub's raw files are sent, with a Content-Length."""
    return (f'HTTP/1.1 200 OK\r\nContent-Type: {content_type}\r\nContent-Length: {len(body)}\r\nConnection: close\r\n\r\n').encode() + body


class ReleaseTestServer:
    def __init__(self, mode='answer', certificate=None, key=None, host='127.0.0.1'):
        if mode not in ('answer', 'silent'):
            raise ValueError(mode)
        self.mode = mode
        self.context = None
        if certificate:
            self.context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            self.context.minimum_version = ssl.TLSVersion.TLSv1_2
            self.context.load_cert_chain(str(certificate), str(key))
        self.answer = None
        self.release = None
        self.answers = None
        self.connections = 0
        self.durations = []
        self.handshake_failures = 0
        self.requests = []
        self._stop = threading.Event()
        self._listener = socket.create_server((host, 0))
        self._listener.settimeout(.2)
        self.port = self._listener.getsockname()[1]
        self._thread = threading.Thread(target=self._serve, daemon=True)
        self._thread.start()

    def close(self):
        self._stop.set()
        self._thread.join(timeout=10)
        self._listener.close()

    def __enter__(self):
        return self

    def __exit__(self, *exc):
        self.close()

    def _serve(self):
        while not self._stop.is_set():
            try:
                conn, _ = self._listener.accept()
            except (socket.timeout, OSError):
                continue
            self.connections += 1
            accepted = time.monotonic()
            try:
                self._session(conn)
            except (OSError, ssl.SSLError, ValueError):
                pass
            finally:
                try:
                    conn.close()
                except OSError:
                    pass
                self.durations.append(time.monotonic() - accepted)

    def _session(self, conn):
        if self.mode == 'silent':
            # Hold the connection open, saying nothing, until the client gives up or the server stops.
            conn.settimeout(.2)
            while not self._stop.is_set():
                try:
                    if conn.recv(4096) == b'':
                        return
                except socket.timeout:
                    continue
            return
        conn.settimeout(30)
        try:
            tls = self.context.wrap_socket(conn, server_side=True)
        except (ssl.SSLError, OSError):
            self.handshake_failures += 1
            raise
        try:
            received = b''
            while b'\r\n\r\n' not in received and len(received) < 65536:
                chunk = tls.recv(4096)
                if not chunk:
                    return
                received += chunk
            request = received.split(b'\r\n\r\n', 1)[0].decode('latin-1').split('\r\n')
            self.requests.append(request)
            if self.answers is not None:
                parts = request[0].split(' ')
                answer = self.answers.get(parts[1] if len(parts) == 3 else '', NOT_FOUND)
            else:
                answer = self.answer if self.answer is not None else json_answer(self.release or {})
            # Large answers go in pieces, as a server sends them; the client may stop reading once it has seen enough.
            for start in range(0, len(answer), 16384):
                tls.sendall(answer[start:start + 16384])
            try:
                tls.unwrap()
            except (ssl.SSLError, OSError):
                pass
        finally:
            try:
                tls.close()
            except OSError:
                pass
