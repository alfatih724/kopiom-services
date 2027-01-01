FROM golang:1.25-alpine AS build
WORKDIR /src
COPY go.mod ./
COPY *.go ./
RUN CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o /realtime .

FROM gcr.io/distroless/static-debian12:nonroot
COPY --from=build /realtime /realtime
ENV REALTIME_ADDR=0.0.0.0:8090
EXPOSE 8090
ENTRYPOINT ["/realtime"]
