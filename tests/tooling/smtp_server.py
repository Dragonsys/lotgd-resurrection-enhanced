"""A loopback SMTP server for the mail tests (maintenance task 6). Nothing leaves the machine: it listens on 127.0.0.1
(or another loopback address the test names), on a port the OS chooses, relays nothing, and keeps each message it
accepts in memory for the test to read.

Modes:
- 'starttls': a plain greeting, STARTTLS offered, AUTH offered only after STARTTLS (port 587's way);
- 'tls': TLS from the first byte (port 465's way);
- 'plain': no TLS at all, and no AUTH (a relay on this machine);
- 'silent': accepts the connection and never says a word;
- 'drip': accepts the connection and sends a greeting one byte every quarter second, so that it never ends in time.

With `users` ({login: password}), MAIL FROM is refused (530) until AUTH PLAIN or AUTH LOGIN succeeds. Every message is
kept as received on the wire (`data`, still dot-stuffed) and as the message itself (`message`, unstuffed), with its
envelope, whether it came over TLS, and the login used (never asserted to be absent: the test reads it to check it).
The certificates come from tests/support/smtp_certificates.php, made fresh by the test.
"""
import base64
import socket
import ssl
import threading


class SmtpTestServer:
    def __init__(self, mode, certificate=None, key=None, users=None, offer_starttls=True, host='127.0.0.1'):
        if mode not in ('starttls', 'tls', 'plain', 'silent', 'drip'):
            raise ValueError(mode)
        self.mode = mode
        self.users = dict(users or {})
        self.offer_starttls = offer_starttls
        self.context = None
        if certificate:
            self.context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            self.context.minimum_version = ssl.TLSVersion.TLSv1_2
            self.context.load_cert_chain(str(certificate), str(key))
        self.messages = []
        self.connections = 0
        self.handshake_failures = 0
        self.commands = []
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
            conn.settimeout(60)
            held = [conn]
            try:
                self._session(conn, held)
            except (OSError, ssl.SSLError, ValueError):
                pass
            finally:
                for thing in reversed(held):
                    try:
                        thing.close()
                    except OSError:
                        pass

    def _session(self, conn, held):
        if self.mode == 'silent':
            conn.settimeout(.2)
            while not self._stop.is_set():
                try:
                    if conn.recv(4096) == b'':
                        return
                except socket.timeout:
                    continue
            return
        if self.mode == 'drip':
            for byte in b'220 ' + b'.' * 400 + b'\r\n':
                conn.sendall(bytes([byte]))
                if self._stop.wait(.25):
                    return
            return
        secure = False
        if self.mode == 'tls':
            try:
                conn = self.context.wrap_socket(conn, server_side=True)
            except (ssl.SSLError, OSError):
                self.handshake_failures += 1
                return
            held.append(conn)
            secure = True
        reader = conn.makefile('rb')
        held.append(reader)
        conn.sendall(b'220 localhost Resurrection test SMTP\r\n')
        login = None
        envelope = None
        while True:
            line = reader.readline(4096)
            if not line:
                return
            command = line.rstrip(b'\r\n').decode('latin-1')
            verb = command.split(' ', 1)[0].upper()
            self.commands.append(verb if verb in ('AUTH',) else command)
            if verb == 'EHLO':
                lines = ['localhost greets ' + command[5:]]
                if self.mode == 'starttls' and not secure and self.offer_starttls:
                    lines.append('STARTTLS')
                if self.users and secure:
                    lines.append('AUTH PLAIN LOGIN')
                lines.append('8BITMIME')
                conn.sendall(''.join(f'250{"-" if i < len(lines) - 1 else " "}{text}\r\n' for i, text in enumerate(lines)).encode())
            elif verb == 'STARTTLS' and self.mode == 'starttls' and not secure:
                conn.sendall(b'220 Ready to start TLS\r\n')
                try:
                    conn = self.context.wrap_socket(conn, server_side=True)
                except (ssl.SSLError, OSError):
                    self.handshake_failures += 1
                    return
                held.append(conn)
                reader = conn.makefile('rb')
                held.append(reader)
                secure = True
            elif verb == 'AUTH' and self.users and secure:
                parts = command.split(' ')
                mechanism = parts[1].upper() if len(parts) > 1 else ''
                if mechanism == 'PLAIN' and len(parts) == 3:
                    _, user, password = base64.b64decode(parts[2]).decode('utf-8').split('\0')
                elif mechanism == 'LOGIN':
                    conn.sendall(b'334 VXNlcm5hbWU6\r\n')
                    user = base64.b64decode(reader.readline(4096).strip()).decode('utf-8')
                    conn.sendall(b'334 UGFzc3dvcmQ6\r\n')
                    password = base64.b64decode(reader.readline(4096).strip()).decode('utf-8')
                else:
                    conn.sendall(b'504 Unrecognized authentication type\r\n')
                    continue
                if self.users.get(user) == password:
                    login = (mechanism, user, password)
                    conn.sendall(b'235 Authentication successful\r\n')
                else:
                    conn.sendall(b'535 Authentication credentials invalid\r\n')
            elif verb == 'MAIL':
                if self.users and login is None:
                    conn.sendall(b'530 Authentication required\r\n')
                    continue
                envelope = {'from': command[10:].strip('<>'), 'to': []}
                conn.sendall(b'250 OK\r\n')
            elif verb == 'RCPT' and envelope is not None:
                envelope['to'].append(command[8:].strip('<>'))
                conn.sendall(b'250 OK\r\n')
            elif verb == 'DATA' and envelope is not None and envelope['to']:
                conn.sendall(b'354 End data with <CR><LF>.<CR><LF>\r\n')
                data = b''
                while not data.endswith(b'\r\n.\r\n'):
                    chunk = reader.readline(65536)
                    if not chunk:
                        return
                    data += chunk
                lines = data[:-3].split(b'\r\n')
                message = b'\r\n'.join(line[1:] if line.startswith(b'.') else line for line in lines)
                self.messages.append({'from': envelope['from'], 'to': list(envelope['to']), 'data': data, 'message': message,
                                      'tls': secure, 'login': login})
                envelope = None
                conn.sendall(b'250 OK queued\r\n')
            elif verb == 'QUIT':
                conn.sendall(b'221 Bye\r\n')
                return
            else:
                conn.sendall(b'502 Command not implemented\r\n')
