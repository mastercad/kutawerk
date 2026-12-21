FROM mysql:8.4@sha256:dda33f32f0a2dce4cdbf3ffc3ea4db2a99d8f3fa4f22ad41986995f5b9fa46e5

RUN microdnf -y upgrade \
    && microdnf clean all \
    && rpm -e mysql-shell \
    && sed -i 's@exec gosu mysql @exec /usr/sbin/chroot --userspec=mysql:mysql / @' /usr/local/bin/docker-entrypoint.sh \
    && grep -Fq 'exec /usr/sbin/chroot --userspec=mysql:mysql / ' /usr/local/bin/docker-entrypoint.sh \
    && unlink /usr/local/bin/gosu \
    && /usr/sbin/chroot --userspec=mysql:mysql / /usr/bin/true
