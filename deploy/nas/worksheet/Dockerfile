FROM python:3.12-alpine
WORKDIR /router
COPY direct.py gateway.py ./
USER 65534:65534
CMD ["python","-B","gateway.py"]
