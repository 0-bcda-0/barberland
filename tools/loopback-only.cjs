// Restrict this development process before Playground creates any TCP listener.
// Unix-domain sockets are unchanged. This does not change hosting/network settings.
const net = require('node:net');
const listen = net.Server.prototype.listen;
net.Server.prototype.listen = function (...args) {
    if (args[0] && typeof args[0] === 'object' && 'port' in args[0]) {
        args[0] = { ...args[0], host: '127.0.0.1' };
    } else if (typeof args[0] === 'number') {
        if (typeof args[1] === 'string') args[1] = '127.0.0.1';
        else args.splice(1, 0, '127.0.0.1');
    }
    return Reflect.apply(listen, this, args);
};
