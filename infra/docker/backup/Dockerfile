# Sauvegarde : client MySQL officiel (mysqldump compatible 8.4) + restic (chiffrement AES-256).
ARG MYSQL_TAG=8.4
ARG RESTIC_TAG=0.18.1

FROM restic/restic:${RESTIC_TAG} AS restic

FROM mysql:${MYSQL_TAG}
COPY --from=restic /usr/bin/restic /usr/local/bin/restic
COPY infra/backup/backup.sh infra/backup/restore-test.sh /usr/local/bin/
RUN chmod 0755 /usr/local/bin/backup.sh /usr/local/bin/restore-test.sh
ENTRYPOINT ["/usr/local/bin/backup.sh"]
CMD ["--loop"]
